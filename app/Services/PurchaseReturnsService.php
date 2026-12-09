<?php

namespace App\Services;

use App\Models\CashAccount;
use App\Models\JournalEntry;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase returns mirror sales returns on the payable side: quantities are
 * checked against the original purchase line, stock is decreased through the
 * existing StockService, payables/cash move once, and a balanced journal is
 * posted through JournalService.
 */
class PurchaseReturnsService
{
    public function __construct(
        private readonly ReturnAccountingService $accounting,
        private readonly ReturnStockService $stock,
        private readonly StockValuationService $valuation,
        private readonly CashAccountService $accounts,
        private readonly PaymentService $payments,
        private readonly ReturnAuditService $audit,
    ) {
    }

    public function create(array $data, ?User $user): PurchaseReturn
    {
        return DB::transaction(function () use ($data, $user) {
            $purchase = Purchase::query()->whereKey((int) $data['purchase_id'])->lockForUpdate()->firstOrFail();
            $this->assertInvoice($purchase);

            $built = $this->buildLines($purchase, null, $data['items'] ?? []);
            $settlement = (string) $data['settlement'];
            $account = $this->assertSettlement($settlement, $data['account_id'] ?? null, $built['amount']);

            $return = PurchaseReturn::create([
                'return_number' => PurchaseReturn::generateReturnNumber(),
                'purchase_id' => $purchase->id,
                'party_id' => $purchase->party_id,
                'return_date' => $data['return_date'],
                'reason' => $data['reason'],
                'settlement' => $settlement,
                'account_id' => $account?->id,
                'return_amount' => $built['amount'],
                'inventory_cost' => $built['inventory_cost'],
                'adjustment_amount' => in_array($settlement, [PurchaseReturn::SETTLEMENT_INVOICE, PurchaseReturn::SETTLEMENT_CREDIT], true)
                    ? $built['amount'] : 0,
                'notes' => $data['notes'] ?? null,
                'status' => PurchaseReturn::STATUS_APPROVED,
                'created_by' => $user?->id,
                'approved_by' => $user?->id,
                'approved_at' => now(),
            ]);

            foreach ($built['lines'] as $line) {
                $return->items()->create($line);
            }

            $this->applyEffects($return->fresh(), $user);
            $this->audit->log('purchase', $return->id, 'created', $user?->id, [
                'return_number' => $return->return_number,
                'amount' => $built['amount'],
                'settlement' => $settlement,
                'items' => $built['lines'],
            ]);

            return $return->fresh();
        });
    }

    public function update(PurchaseReturn $return, array $data, ?User $user): PurchaseReturn
    {
        if ($return->isCancelled()) {
            throw ValidationException::withMessages(['return' => 'A cancelled purchase return cannot be edited.']);
        }

        return DB::transaction(function () use ($return, $data, $user) {
            $purchase = Purchase::query()->whereKey($return->purchase_id)->lockForUpdate()->firstOrFail();
            $this->assertInvoice($purchase);

            $this->reverseEffects($return->fresh(), $user, 'edit');
            $return->forceFill(['status' => PurchaseReturn::STATUS_CANCELLED])->save();
            $return->items()->delete();

            $built = $this->buildLines($purchase, $return, $data['items'] ?? []);
            $settlement = (string) $data['settlement'];
            $account = $this->assertSettlement($settlement, $data['account_id'] ?? null, $built['amount']);

            $return->update([
                'return_date' => $data['return_date'],
                'reason' => $data['reason'],
                'settlement' => $settlement,
                'account_id' => $account?->id,
                'return_amount' => $built['amount'],
                'inventory_cost' => $built['inventory_cost'],
                'adjustment_amount' => in_array($settlement, [PurchaseReturn::SETTLEMENT_INVOICE, PurchaseReturn::SETTLEMENT_CREDIT], true)
                    ? $built['amount'] : 0,
                'notes' => $data['notes'] ?? null,
                'status' => PurchaseReturn::STATUS_APPROVED,
                'effects_reversed' => false,
                'version' => (int) $return->version + 1,
                'approved_by' => $user?->id,
                'approved_at' => now(),
            ]);

            foreach ($built['lines'] as $line) {
                $return->items()->create($line);
            }

            $this->applyEffects($return->fresh(), $user);
            $this->audit->log('purchase', $return->id, 'updated', $user?->id, [
                'version' => $return->version,
                'amount' => $built['amount'],
                'settlement' => $settlement,
                'items' => $built['lines'],
            ]);

            return $return->fresh();
        });
    }

    public function cancel(PurchaseReturn $return, ?User $user): PurchaseReturn
    {
        if ($return->isCancelled()) {
            throw ValidationException::withMessages(['return' => 'This purchase return is already cancelled.']);
        }

        return DB::transaction(function () use ($return, $user) {
            $this->reverseEffects($return->fresh(), $user, 'cancel');

            $return->update([
                'status' => PurchaseReturn::STATUS_CANCELLED,
                'effects_reversed' => true,
            ]);

            $this->recalculateInvoice(Purchase::query()->findOrFail($return->purchase_id));
            $this->audit->log('purchase', $return->id, 'cancelled', $user?->id, [
                'return_number' => $return->return_number,
            ]);

            return $return->fresh();
        });
    }

    private function applyEffects(PurchaseReturn $return, ?User $user): void
    {
        $return->forceFill(['effects_reversed' => false])->save();
        $purchase = Purchase::query()->whereKey($return->purchase_id)->lockForUpdate()->firstOrFail();

        if ($return->isAdjustment()) {
            // Purchase-return adjustments do NOT increase actual `paid_amount` and do NOT create a
            // `PurchasePayment`. Adjusted payable + `due_amount` + supplier credit are recomputed in
            // recalculateInvoice(); accounting handled once by ReturnAccountingService (no duplicate).
            // SETTLEMENT_INVOICE (adjust invoice payable) vs SETTLEMENT_CREDIT (supplier credit) remain distinct.
        } elseif ($return->isRefund()) {
            PurchasePayment::create([
                'purchase_id' => $purchase->id,
                'party_id' => $purchase->party_id,
                'amount' => -round((float) $return->return_amount, 2),
                'payment_date' => $return->return_date?->toDateString(),
                'method' => $return->settlement === PurchaseReturn::SETTLEMENT_BANK ? 'refund_bank' : 'refund_cash',
                'reference' => $return->return_number,
                'notes' => 'Supplier refund received for '.$return->return_number,
                'transaction_number' => $this->payments->nextNumber('purchase_payments', 'PRF'),
                'account_id' => $return->account_id,
                'status' => 'completed',
            ]);
        }

        $this->stock->applyPurchaseReturn($return->load('items'), $user?->id);

        $entry = $this->accounting->postPurchaseReturn($return->load('purchase'));
        $return->forceFill([
            'journal_entry_id' => $entry?->id,
            'effects_reversed' => false,
        ])->save();

        $this->recalculateInvoice($purchase->fresh());
    }

    private function reverseEffects(PurchaseReturn $return, ?User $user, string $reason): void
    {
        if ($return->effects_reversed) {
            return;
        }

        $purchase = Purchase::query()->whereKey($return->purchase_id)->lockForUpdate()->firstOrFail();

        if ($return->isAdjustment()) {
            // no `paid_amount` / `PurchasePayment` was created in applyEffects; nothing to reverse here.
            // adjusted payable + due recomputed in recalculateInvoice; accounting reversal below.
        } elseif ($return->isRefund()) {
            PurchasePayment::create([
                'purchase_id' => $purchase->id,
                'party_id' => $purchase->party_id,
                'amount' => round((float) $return->return_amount, 2),
                'payment_date' => now()->toDateString(),
                'method' => 'refund_reversal',
                'reference' => $return->return_number,
                'notes' => 'Reversal of supplier refund for '.$return->return_number.' ('.$reason.')',
                'transaction_number' => $this->payments->nextNumber('purchase_payments', 'PRV'),
                'account_id' => $return->account_id,
                'status' => 'completed',
            ]);
        }

        $this->stock->reversePurchaseReturn($return->load('items'), $user?->id);

        $this->accounting->reverse(
            $return->journal_entry_id ? JournalEntry::query()->find($return->journal_entry_id) : null,
            $this->accounting->reversalReference('purchase_return', $return->id, (int) $return->version),
            'Reversal ('.$reason.') of purchase return '.$return->return_number,
            $user?->id
        );

        $return->forceFill(['effects_reversed' => true])->save();
    }

    private function buildLines(Purchase $purchase, ?PurchaseReturn $excluded, array $submitted): array
    {
        if ($submitted === []) {
            throw ValidationException::withMessages(['items' => 'Select at least one returned product.']);
        }

        $items = $purchase->load('items.product')->items->keyBy('id');
        $used = DB::table('purchase_return_items')
            ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_items.purchase_return_id')
            ->where('purchase_returns.purchase_id', $purchase->id)
            ->where('purchase_returns.status', PurchaseReturn::STATUS_APPROVED)
            ->when($excluded, fn ($query) => $query->where('purchase_return_items.purchase_return_id', '!=', $excluded->id))
            ->selectRaw('purchase_item_id, COALESCE(SUM(quantity), 0) AS used')
            ->groupBy('purchase_item_id')
            ->pluck('used', 'purchase_item_id');

        $priorAmount = (float) PurchaseReturn::query()
            ->where('purchase_id', $purchase->id)
            ->where('status', PurchaseReturn::STATUS_APPROVED)
            ->when($excluded, fn ($query) => $query->where('id', '!=', $excluded->id))
            ->sum('return_amount');
        $remainingValue = round((float) $purchase->grand_total - $priorAmount, 2);

        $lines = [];
        $amount = 0.0;
        $inventoryCost = 0.0;

        foreach ($submitted as $submittedItem) {
            $purchaseItemId = (int) ($submittedItem['purchase_item_id'] ?? 0);
            $quantity = round((float) ($submittedItem['quantity'] ?? 0), 3);
            $condition = (string) ($submittedItem['condition'] ?? PurchaseReturn::CONDITION_GOOD);
            $note = trim((string) ($submittedItem['note'] ?? ''));
            $purchaseItem = $items->get($purchaseItemId);

            if (! $purchaseItem) {
                throw ValidationException::withMessages(['items' => 'One of the selected products is not on this invoice.']);
            }
            if ($quantity <= 0) {
                throw ValidationException::withMessages(['items' => 'Return quantity must be greater than zero.']);
            }
            if (! in_array($condition, [PurchaseReturn::CONDITION_GOOD, PurchaseReturn::CONDITION_DAMAGED], true)) {
                throw ValidationException::withMessages(['items' => 'Choose a valid product condition.']);
            }

            $alreadyReturned = (float) ($used->get($purchaseItemId) ?? 0);
            $available = round((float) $purchaseItem->quantity - $alreadyReturned, 3);

            if ($quantity > $available + 0.0001) {
                throw ValidationException::withMessages([
                    'items' => 'Return quantity for '.$purchaseItem->product?->product_name.' exceeds the remaining returnable quantity ('.number_format($available, 3).').',
                ]);
            }

            $gross = round($quantity * (float) $purchaseItem->purchase_price, 2);
            $lineDiscount = (float) $purchaseItem->quantity > 0
                ? round((float) $purchaseItem->discount * $quantity / (float) $purchaseItem->quantity, 2)
                : 0;
            $lineNet = round(max(0, $gross - $lineDiscount), 2);
            $invoiceShare = (float) $purchase->subtotal > 0
                ? round((float) $purchase->discount_amount * $lineNet / (float) $purchase->subtotal, 2)
                : 0;

            $unitCost = round((float) $purchaseItem->purchase_price, 2);
            $lineAmount = round(max(0, $lineNet - $invoiceShare), 2);

            $lines[] = [
                'purchase_item_id' => $purchaseItemId,
                'product_id' => (int) $purchaseItem->product_id,
                'quantity' => $quantity,
                'unit_price' => (float) $purchaseItem->purchase_price,
                'discount' => round($lineDiscount + $invoiceShare, 2),
                'amount' => $lineAmount,
                'unit_cost' => $unitCost,
                'condition' => $condition,
                'note' => $note !== '' ? $note : null,
            ];

            $amount = round($amount + $lineAmount, 2);
            $inventoryCost = round($inventoryCost + $quantity * $unitCost, 2);
        }

        if ($amount > $remainingValue + 0.02) {
            throw ValidationException::withMessages([
                'items' => 'Return amount exceeds the invoice\'s remaining value ('.number_format(max(0, $remainingValue), 2).').',
            ]);
        }

        return ['lines' => $lines, 'amount' => $amount, 'inventory_cost' => $inventoryCost];
    }

    private function assertInvoice(Purchase $purchase): void
    {
        if ($purchase->isCancelled()) {
            throw ValidationException::withMessages(['purchase_id' => 'Cancelled invoices cannot be returned.']);
        }
    }

    private function assertSettlement(string $settlement, mixed $accountId, float $amount): ?CashAccount
    {
        $allowed = [
            PurchaseReturn::SETTLEMENT_INVOICE,
            PurchaseReturn::SETTLEMENT_CREDIT,
            PurchaseReturn::SETTLEMENT_CASH,
            PurchaseReturn::SETTLEMENT_BANK,
        ];

        if (! in_array($settlement, $allowed, true)) {
            throw ValidationException::withMessages(['settlement' => 'Choose a valid settlement method.']);
        }

        if (! in_array($settlement, [PurchaseReturn::SETTLEMENT_CASH, PurchaseReturn::SETTLEMENT_BANK], true)) {
            return null;
        }

        if (! $accountId) {
            throw ValidationException::withMessages(['account_id' => 'Choose the account for this supplier refund.']);
        }

        $account = CashAccount::query()->find((int) $accountId);

        if (! $account) {
            throw ValidationException::withMessages(['account_id' => 'Select a valid cash or bank account.']);
        }

        $expected = $settlement === PurchaseReturn::SETTLEMENT_BANK
            ? CashAccount::TYPE_BANK
            : CashAccount::TYPE_CASH;

        if ($account->account_type !== $expected) {
            throw ValidationException::withMessages([
                'account_id' => 'The selected account must be a '.ucfirst($expected).' account.',
            ]);
        }

        if ($account->status !== CashAccount::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['account_id' => 'This account is inactive.']);
        }

        // Supplier refunds bring money in, so no balance check is needed.
        return $account;
    }

    private function paymentStatus(Purchase $purchase, float $due): string
    {
        if ($due <= 0) {
            return Purchase::PAYMENT_PAID;
        }

        return (float) $purchase->paid_amount > 0 ? Purchase::PAYMENT_PARTIAL : Purchase::PAYMENT_UNPAID;
    }

    private function recalculateInvoice(Purchase $purchase): void
    {
        $total = (float) PurchaseReturn::query()->where('purchase_id', $purchase->id)
            ->where('status', PurchaseReturn::STATUS_APPROVED)->sum('return_amount');

        $purchased = (float) $purchase->items()->sum('quantity');
        $returned = (float) DB::table('purchase_return_items')
            ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_items.purchase_return_id')
            ->where('purchase_returns.purchase_id', $purchase->id)
            ->where('purchase_returns.status', PurchaseReturn::STATUS_APPROVED)
            ->sum('purchase_return_items.quantity');

        $status = $returned <= 0.0001 ? 'none'
            : ($returned + 0.0001 >= $purchased ? 'full' : 'partial');

        // Adjusted purchase payable = grand_total - approved returns; never negative.
        $grandTotal = round((float) $purchase->grand_total, 2);
        $returnedAmount = round($total, 2);
        $adjustedTotal = round(max(0.0, $grandTotal - $returnedAmount), 2);
        $paid = round((float) $purchase->paid_amount, 2); // actual cash/bank payments only
        $dueAmount = round(max(0.0, $adjustedTotal - $paid), 2); // due_amount never negative
        // Excess paid after returns = supplier credit / advance / refundable balance (not negative due).
        $supplierCredit = round(max(0.0, $paid - $adjustedTotal), 2);

        $purchase->update([
            'returned_amount' => $returnedAmount,
            'return_status' => $status,
            'due_amount' => $dueAmount,
            'payment_status' => $this->paymentStatus($purchase, $dueAmount),
        ]);

        foreach ($purchase->items as $item) {
            $itemReturned = (float) DB::table('purchase_return_items')
                ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_items.purchase_return_id')
                ->where('purchase_return_items.purchase_item_id', $item->id)
                ->where('purchase_returns.status', PurchaseReturn::STATUS_APPROVED)
                ->sum('purchase_return_items.quantity');

            $item->update(['returned_quantity' => round($itemReturned, 3)]);
        }

        if ($purchase->broker_id && \Illuminate\Support\Facades\Schema::hasTable('broker_commissions')) {
            app(BrokerCommissionService::class)->syncAfterReturn($purchase->fresh(), \App\Models\BrokerCommission::SOURCE_PURCHASE, auth()->id());
        }
    }
}
