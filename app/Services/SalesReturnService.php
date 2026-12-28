<?php

namespace App\Services;

use App\Models\CashAccount;
use App\Models\JournalEntry;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sales returns are new source documents layered over the existing sale,
 * stock, payment and journal systems:
 *
 *  - quantities are validated against the original sale line minus prior
 *    approved returns (permanently stored in sale_items.returned_quantity);
 *  - an invoice adjustment reduces the sale's due amount (customer receivable);
 *  - a cash/bank refund writes a negative sale payment so the existing Cash
 *    Book / Bank Book and cash balances move exactly once;
 *  - stock comes back through StockService, and balanced journals are posted
 *    through JournalService (contra revenue + inventory/COGS reversal).
 */
class SalesReturnService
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

    public function create(array $data, ?User $user): SaleReturn
    {
        return DB::transaction(function () use ($data, $user) {
            $sale = Sale::query()->whereKey((int) $data['sale_id'])->lockForUpdate()->firstOrFail();
            $this->assertInvoice($sale);

            $built = $this->buildLines($sale, null, $data['items'] ?? []);
            $settlement = (string) $data['settlement'];
            $account = $this->assertSettlement($settlement, $data['account_id'] ?? null, $built['amount']);

            $return = SaleReturn::create([
                'return_number' => SaleReturn::generateReturnNumber(),
                'sale_id' => $sale->id,
                'party_id' => $sale->party_id,
                'warehouse_id' => ! empty($data['warehouse_id']) ? (int) $data['warehouse_id'] : $sale->warehouse_id,
                'return_date' => $data['return_date'],
                'reason' => $data['reason'],
                'settlement' => $settlement,
                'account_id' => $account?->id,
                'return_amount' => $built['amount'],
                'inventory_cost' => $built['inventory_cost'],
                'adjustment_amount' => in_array($settlement, [SaleReturn::SETTLEMENT_INVOICE, SaleReturn::SETTLEMENT_CREDIT], true)
                    ? $built['amount'] : 0,
                'notes' => $data['notes'] ?? null,
                'status' => SaleReturn::STATUS_APPROVED,
                'created_by' => $user?->id,
                'approved_by' => $user?->id,
                'approved_at' => now(),
            ]);

            foreach ($built['lines'] as $line) {
                $return->items()->create($line);
            }

            $this->applyEffects($return->fresh(), $user);
            $this->audit->log('sale', $return->id, 'created', $user?->id, [
                'return_number' => $return->return_number,
                'amount' => $built['amount'],
                'settlement' => $settlement,
                'items' => $built['lines'],
            ]);

            return $return->fresh();
        });
    }

    public function update(SaleReturn $return, array $data, ?User $user): SaleReturn
    {
        if ($return->isCancelled()) {
            throw ValidationException::withMessages(['return' => 'A cancelled sales return cannot be edited.']);
        }

        return DB::transaction(function () use ($return, $data, $user) {
            $sale = Sale::query()->whereKey($return->sale_id)->lockForUpdate()->firstOrFail();
            $this->assertInvoice($sale);

            // Reverse everything the old version did, then rebuild from source.
            $this->reverseEffects($return->fresh(), $user, 'edit');
            $return->forceFill(['status' => SaleReturn::STATUS_CANCELLED])->save();
            $return->items()->delete();

            $built = $this->buildLines($sale, $return, $data['items'] ?? []);
            $settlement = (string) $data['settlement'];
            $account = $this->assertSettlement($settlement, $data['account_id'] ?? null, $built['amount']);

            $return->update([
                'warehouse_id' => ! empty($data['warehouse_id']) ? (int) $data['warehouse_id'] : $return->warehouse_id,
                'return_date' => $data['return_date'],
                'reason' => $data['reason'],
                'settlement' => $settlement,
                'account_id' => $account?->id,
                'return_amount' => $built['amount'],
                'inventory_cost' => $built['inventory_cost'],
                'adjustment_amount' => in_array($settlement, [SaleReturn::SETTLEMENT_INVOICE, SaleReturn::SETTLEMENT_CREDIT], true)
                    ? $built['amount'] : 0,
                'notes' => $data['notes'] ?? null,
                'status' => SaleReturn::STATUS_APPROVED,
                'effects_reversed' => false,
                'version' => (int) $return->version + 1,
                'approved_by' => $user?->id,
                'approved_at' => now(),
            ]);

            foreach ($built['lines'] as $line) {
                $return->items()->create($line);
            }

            $this->applyEffects($return->fresh(), $user);
            $this->audit->log('sale', $return->id, 'updated', $user?->id, [
                'version' => $return->version,
                'amount' => $built['amount'],
                'settlement' => $settlement,
                'items' => $built['lines'],
            ]);

            return $return->fresh();
        });
    }

    public function cancel(SaleReturn $return, ?User $user): SaleReturn
    {
        if ($return->isCancelled()) {
            throw ValidationException::withMessages(['return' => 'This sales return is already cancelled.']);
        }

        return DB::transaction(function () use ($return, $user) {
            $this->reverseEffects($return->fresh(), $user, 'cancel');

            $return->update([
                'status' => SaleReturn::STATUS_CANCELLED,
                'effects_reversed' => true,
            ]);

            $this->recalculateInvoice(Sale::query()->findOrFail($return->sale_id));
            $this->audit->log('sale', $return->id, 'cancelled', $user?->id, [
                'return_number' => $return->return_number,
            ]);

            return $return->fresh();
        });
    }

    /** Apply invoice/payment, stock and accounting effects exactly once. */
    private function applyEffects(SaleReturn $return, ?User $user): void
    {
        $return->forceFill(['effects_reversed' => false])->save();
        $sale = Sale::query()->whereKey($return->sale_id)->lockForUpdate()->firstOrFail();

        if ($return->isAdjustment()) {
            // Keep the invoice invariant due = grand_total - paid_amount. The
            // credit is recorded as a non-cash payment row so future receipts
            // see the correct outstanding amount; it is excluded from the cash
            // book and party ledger to avoid double counting.
            $newPaid = round((float) $sale->paid_amount + (float) $return->adjustment_amount, 2);
            $newDue = round((float) $sale->grand_total - $newPaid, 2);
            $sale->update([
                'paid_amount' => $newPaid,
                'due_amount' => $newDue,
                'payment_status' => $this->paymentStatus($sale, $newDue),
            ]);

            SalePayment::create([
                'sale_id' => $sale->id,
                'party_id' => $sale->party_id,
                'warehouse_id' => ! empty($data['warehouse_id']) ? (int) $data['warehouse_id'] : $sale->warehouse_id,
                'amount' => round((float) $return->adjustment_amount, 2),
                'payment_date' => $return->return_date?->toDateString(),
                'method' => 'credit_adjust',
                'reference' => $return->return_number,
                'notes' => 'Non-cash credit applied to '.$return->return_number,
                'transaction_number' => $this->payments->nextNumber('sale_payments', 'RAD'),
                'account_id' => null,
                'status' => 'completed',
            ]);
        } elseif ($return->isRefund()) {
            SalePayment::create([
                'sale_id' => $sale->id,
                'party_id' => $sale->party_id,
                'warehouse_id' => ! empty($data['warehouse_id']) ? (int) $data['warehouse_id'] : $sale->warehouse_id,
                'amount' => -round((float) $return->return_amount, 2),
                'payment_date' => $return->return_date?->toDateString(),
                'method' => $return->settlement === SaleReturn::SETTLEMENT_BANK ? 'refund_bank' : 'refund_cash',
                'reference' => $return->return_number,
                'notes' => 'Refund issued for '.$return->return_number,
                'transaction_number' => $this->payments->nextNumber('sale_payments', 'SRF'),
                'account_id' => $return->account_id,
                'status' => 'completed',
            ]);
        }

        $this->stock->applySaleReturn($return->load('items'), $user?->id);

        $entry = $this->accounting->postSaleReturn($return->load('sale'));
        $inventoryEntry = $this->accounting->postSaleInventoryReversal($return);
        $return->forceFill([
            'journal_entry_id' => $entry?->id,
            'inventory_journal_entry_id' => $inventoryEntry?->id,
            'effects_reversed' => false,
        ])->save();

        $this->recalculateInvoice($sale->fresh());
    }

    /** Undo every effect of the current version; guarded by effects_reversed. */
    private function reverseEffects(SaleReturn $return, ?User $user, string $reason): void
    {
        if ($return->effects_reversed) {
            return;
        }

        $sale = Sale::query()->whereKey($return->sale_id)->lockForUpdate()->firstOrFail();

        if ($return->isAdjustment() && (float) $return->adjustment_amount != 0) {
            $newPaid = round((float) $sale->paid_amount - (float) $return->adjustment_amount, 2);
            $newDue = round((float) $sale->grand_total - $newPaid, 2);
            $sale->update([
                'paid_amount' => $newPaid,
                'due_amount' => $newDue,
                'payment_status' => $this->paymentStatus($sale, $newDue),
            ]);

            SalePayment::create([
                'sale_id' => $sale->id,
                'party_id' => $sale->party_id,
                'warehouse_id' => ! empty($data['warehouse_id']) ? (int) $data['warehouse_id'] : $sale->warehouse_id,
                'amount' => -round((float) $return->adjustment_amount, 2),
                'payment_date' => now()->toDateString(),
                'method' => 'credit_reverse',
                'reference' => $return->return_number,
                'notes' => 'Reversal of credit for '.$return->return_number.' ('.$reason.')',
                'transaction_number' => $this->payments->nextNumber('sale_payments', 'RAV'),
                'account_id' => null,
                'status' => 'completed',
            ]);
        } elseif ($return->isRefund()) {
            SalePayment::create([
                'sale_id' => $sale->id,
                'party_id' => $sale->party_id,
                'warehouse_id' => ! empty($data['warehouse_id']) ? (int) $data['warehouse_id'] : $sale->warehouse_id,
                'amount' => round((float) $return->return_amount, 2),
                'payment_date' => now()->toDateString(),
                'method' => 'refund_reversal',
                'reference' => $return->return_number,
                'notes' => 'Reversal of refund for '.$return->return_number.' ('.$reason.')',
                'transaction_number' => $this->payments->nextNumber('sale_payments', 'SRV'),
                'account_id' => $return->account_id,
                'status' => 'completed',
            ]);
        }

        $this->stock->reverseSaleReturn($return->load('items'), $user?->id);

        $this->accounting->reverse(
            $return->journal_entry_id ? JournalEntry::query()->find($return->journal_entry_id) : null,
            $this->accounting->reversalReference('sale_return', $return->id, (int) $return->version),
            'Reversal ('.$reason.') of sales return '.$return->return_number,
            $user?->id
        );
        $this->accounting->reverse(
            $return->inventory_journal_entry_id ? JournalEntry::query()->find($return->inventory_journal_entry_id) : null,
            $this->accounting->reversalReference('sale_return_inventory', $return->id, (int) $return->version),
            'Reversal ('.$reason.') of inventory effect for '.$return->return_number,
            $user?->id
        );

        $return->forceFill(['effects_reversed' => true])->save();
    }

    /** Server-side authority for every returned quantity and amount. */
    private function buildLines(Sale $sale, ?SaleReturn $excluded, array $submitted): array
    {
        if ($submitted === []) {
            throw ValidationException::withMessages(['items' => 'Select at least one returned product.']);
        }

        $items = $sale->load('items.product')->items->keyBy('id');
        $used = DB::table('sale_return_items')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->where('sale_returns.sale_id', $sale->id)
            ->where('sale_returns.status', SaleReturn::STATUS_APPROVED)
            ->when($excluded, fn ($query) => $query->where('sale_return_items.sale_return_id', '!=', $excluded->id))
            ->selectRaw('sale_item_id, COALESCE(SUM(quantity), 0) AS used')
            ->groupBy('sale_item_id')
            ->pluck('used', 'sale_item_id');

        $priorAmount = (float) SaleReturn::query()
            ->where('sale_id', $sale->id)
            ->where('status', SaleReturn::STATUS_APPROVED)
            ->when($excluded, fn ($query) => $query->where('id', '!=', $excluded->id))
            ->sum('return_amount');
        $remainingValue = round((float) $sale->grand_total - $priorAmount, 2);

        $lines = [];
        $amount = 0.0;
        $inventoryCost = 0.0;

        foreach ($submitted as $submittedItem) {
            $saleItemId = (int) ($submittedItem['sale_item_id'] ?? 0);
            $quantity = round((float) ($submittedItem['quantity'] ?? 0), 3);
            $condition = (string) ($submittedItem['condition'] ?? SaleReturn::CONDITION_GOOD);
            $note = trim((string) ($submittedItem['note'] ?? ''));
            $saleItem = $items->get($saleItemId);

            if (! $saleItem) {
                throw ValidationException::withMessages(['items' => 'One of the selected products is not on this invoice.']);
            }
            if ($quantity <= 0) {
                throw ValidationException::withMessages(['items' => 'Return quantity must be greater than zero.']);
            }
            if (! in_array($condition, [SaleReturn::CONDITION_GOOD, SaleReturn::CONDITION_DAMAGED], true)) {
                throw ValidationException::withMessages(['items' => 'Choose a valid product condition.']);
            }

            $alreadyReturned = (float) ($used->get($saleItemId) ?? 0);
            $available = round((float) $saleItem->quantity - $alreadyReturned, 3);

            if ($quantity > $available + 0.0001) {
                throw ValidationException::withMessages([
                    'items' => 'Return quantity for '.$saleItem->product?->product_name.' exceeds the remaining returnable quantity ('.number_format($available, 3).').',
                ]);
            }

            $gross = round($quantity * (float) $saleItem->sale_price, 2);
            $lineDiscount = (float) $saleItem->quantity > 0
                ? round((float) $saleItem->discount * $quantity / (float) $saleItem->quantity, 2)
                : 0;
            $lineNet = round(max(0, $gross - $lineDiscount), 2);
            $invoiceShare = (float) $sale->subtotal > 0
                ? round((float) $sale->discount_amount * $lineNet / (float) $sale->subtotal, 2)
                : 0;

            $unitCost = round($this->valuation->averageCost($saleItem->product), 2);
            $lineAmount = round(max(0, $lineNet - $invoiceShare), 2);

            $lines[] = [
                'sale_item_id' => $saleItemId,
                'product_id' => (int) $saleItem->product_id,
                'quantity' => $quantity,
                'unit_price' => (float) $saleItem->sale_price,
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

    private function assertInvoice(Sale $sale): void
    {
        if ($sale->isCancelled()) {
            throw ValidationException::withMessages(['sale_id' => 'Cancelled invoices cannot be returned.']);
        }
    }

    private function assertSettlement(string $settlement, mixed $accountId, float $amount): ?CashAccount
    {
        $allowed = [
            SaleReturn::SETTLEMENT_INVOICE,
            SaleReturn::SETTLEMENT_CREDIT,
            SaleReturn::SETTLEMENT_CASH,
            SaleReturn::SETTLEMENT_BANK,
        ];

        if (! in_array($settlement, $allowed, true)) {
            throw ValidationException::withMessages(['settlement' => 'Choose a valid settlement method.']);
        }

        if (! in_array($settlement, [SaleReturn::SETTLEMENT_CASH, SaleReturn::SETTLEMENT_BANK], true)) {
            return null;
        }

        if (! $accountId) {
            throw ValidationException::withMessages(['account_id' => 'Choose the account for this refund.']);
        }

        $account = CashAccount::query()->find((int) $accountId);

        if (! $account) {
            throw ValidationException::withMessages(['account_id' => 'Select a valid cash or bank account.']);
        }

        $expected = $settlement === SaleReturn::SETTLEMENT_BANK
            ? CashAccount::TYPE_BANK
            : CashAccount::TYPE_CASH;

        if ($account->account_type !== $expected) {
            throw ValidationException::withMessages([
                'account_id' => 'The selected account must be a '.ucfirst($expected).' account.',
            ]);
        }

        $this->accounts->assertCanDebit($account, $amount);

        return $account;
    }

    private function paymentStatus(Sale $sale, float $due): string
    {
        if ($due <= 0) {
            return Sale::PAYMENT_PAID;
        }

        return (float) $sale->paid_amount > 0 ? Sale::PAYMENT_PARTIAL : Sale::PAYMENT_UNPAID;
    }

    private function recalculateInvoice(Sale $sale): void
    {
        $total = (float) SaleReturn::query()->where('sale_id', $sale->id)
            ->where('status', SaleReturn::STATUS_APPROVED)->sum('return_amount');

        $sold = (float) $sale->items()->sum('quantity');
        $returned = (float) DB::table('sale_return_items')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->where('sale_returns.sale_id', $sale->id)
            ->where('sale_returns.status', SaleReturn::STATUS_APPROVED)
            ->sum('sale_return_items.quantity');

        $status = $returned <= 0.0001 ? 'none'
            : ($returned + 0.0001 >= $sold ? 'full' : 'partial');

        $sale->update([
            'returned_amount' => round($total, 2),
            'return_status' => $status,
        ]);

        foreach ($sale->items as $item) {
            $itemReturned = (float) DB::table('sale_return_items')
                ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
                ->where('sale_return_items.sale_item_id', $item->id)
                ->where('sale_returns.status', SaleReturn::STATUS_APPROVED)
                ->sum('sale_return_items.quantity');

            $item->update(['returned_quantity' => round($itemReturned, 3)]);
        }

        if ($sale->broker_id && \Illuminate\Support\Facades\Schema::hasTable('broker_commissions')) {
            app(BrokerCommissionService::class)->syncAfterReturn($sale->fresh(), \App\Models\BrokerCommission::SOURCE_SALE, auth()->id());
        }
    }
}
