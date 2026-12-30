<?php

namespace App\Services;

use App\Models\Broker;
use App\Models\BrokerAuditLog;
use App\Models\BrokerCommission;
use App\Models\Purchase;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manages broker commission lifecycle for Sales, Purchases, and manual entries.
 */
class BrokerCommissionService
{
    public function __construct(
        private readonly BrokerCommissionCalculator $calculator,
        private readonly BrokerAccountingService $accounting,
    ) {
    }

    public function syncFromSale(Sale $sale, array $input, ?int $userId): ?BrokerCommission
    {
        return $this->syncFromDocument($sale, BrokerCommission::SOURCE_SALE, $input, $userId);
    }

    public function syncFromPurchase(Purchase $purchase, array $input, ?int $userId): ?BrokerCommission
    {
        return $this->syncFromDocument($purchase, BrokerCommission::SOURCE_PURCHASE, $input, $userId);
    }

    public function createManual(array $data, ?int $userId): BrokerCommission
    {
        return DB::transaction(function () use ($data, $userId) {
            $broker = Broker::query()->findOrFail((int) $data['broker_id']);
            if (! $broker->isActive()) {
                throw ValidationException::withMessages(['broker_id' => 'Select an active broker.']);
            }

            $calc = $this->calculator->calculate(
                (float) ($data['deal_amount'] ?? 0),
                (float) ($data['deal_quantity'] ?? 0),
                (string) $data['commission_type'],
                $data['commission_rate']
            );

            if ($calc['commission_amount'] <= 0) {
                throw ValidationException::withMessages(['commission_rate' => 'Commission amount must be greater than zero.']);
            }

            $commission = BrokerCommission::create([
                'commission_number' => BrokerCommission::generateNumber(),
                'broker_id' => $broker->id,
                'source_type' => BrokerCommission::SOURCE_MANUAL,
                'party_id' => ! empty($data['party_id']) ? (int) $data['party_id'] : null,
                'commission_date' => $data['commission_date'],
                'deal_amount' => $calc['deal_amount'],
                'deal_quantity' => $calc['deal_quantity'],
                'commission_type' => $calc['commission_type'],
                'commission_rate' => $calc['commission_rate'],
                'commission_amount' => $calc['commission_amount'],
                'paid_amount' => 0,
                'due_amount' => $calc['commission_amount'],
                'payment_status' => BrokerCommission::PAYMENT_UNPAID,
                'status' => BrokerCommission::STATUS_CONFIRMED,
                'version' => 1,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            $entry = $this->accounting->postCommission($commission->fresh(['broker', 'sale', 'purchase']));
            $commission->forceFill(['journal_entry_id' => $entry?->id])->save();

            $this->audit($commission->id, 'created', $userId, $commission->only([
                'broker_id', 'commission_date', 'commission_type', 'commission_rate', 'commission_amount',
            ]));

            return $commission->fresh();
        });
    }

    public function cancel(BrokerCommission $commission, ?int $userId): BrokerCommission
    {
        return DB::transaction(function () use ($commission, $userId) {
            $commission = BrokerCommission::query()->whereKey($commission->id)->lockForUpdate()->firstOrFail();

            if ($commission->isCancelled()) {
                return $commission;
            }

            if ($commission->source_type !== BrokerCommission::SOURCE_MANUAL) {
                throw ValidationException::withMessages([
                    'commission' => 'Invoice-linked commissions are managed from the linked Sale or Purchase invoice.',
                ]);
            }

            if ((float) $commission->paid_amount > 0.001) {
                throw ValidationException::withMessages([
                    'commission' => 'Cannot cancel commission '.$commission->commission_number.' because payments have already been recorded against it.',
                ]);
            }

            $this->accounting->reverseCommission($commission->fresh(['broker']), $userId, 'cancel');

            $commission->update([
                'status' => BrokerCommission::STATUS_CANCELLED,
                'due_amount' => 0,
                'payment_status' => BrokerCommission::PAYMENT_UNPAID,
            ]);

            $this->audit($commission->id, 'cancelled', $userId, []);

            return $commission->fresh();
        });
    }

    private function syncFromDocument(Sale|Purchase $doc, string $sourceType, array $input, ?int $userId): ?BrokerCommission
    {
        $foreignKey = $sourceType === BrokerCommission::SOURCE_SALE ? 'sale_id' : 'purchase_id';
        $brokerId = ! empty($input['broker_id']) ? (int) $input['broker_id'] : null;

        /** @var BrokerCommission|null $existing */
        $existing = BrokerCommission::query()
            ->where('source_type', $sourceType)
            ->where($foreignKey, $doc->id)
            ->lockForUpdate()
            ->first();

        if ($doc->isCancelled() || $brokerId === null) {
            if ($brokerId === null) {
                $doc->forceFill([
                    'broker_id' => null,
                    'broker_commission_type' => null,
                    'broker_commission_rate' => 0,
                    'broker_commission_amount' => 0,
                ])->save();
            }

            if ($existing && $existing->isConfirmed()) {
                if ((float) $existing->paid_amount > 0.001) {
                    throw ValidationException::withMessages([
                        'broker_id' => 'Cannot remove broker or cancel invoice because commission '.$existing->commission_number.' already has payments recorded. Cancel the broker payment first.',
                    ]);
                }

                $this->accounting->reverseCommission($existing->fresh(['broker', 'sale', 'purchase']), $userId, $doc->isCancelled() ? 'invoice_cancel' : 'broker_removed');

                $existing->update([
                    'status' => BrokerCommission::STATUS_CANCELLED,
                    'due_amount' => 0,
                    'payment_status' => BrokerCommission::PAYMENT_UNPAID,
                ]);

                $this->audit($existing->id, 'cancelled', $userId, ['reason' => $doc->isCancelled() ? 'invoice_cancelled' : 'broker_removed']);
            }

            return null;
        }

        $broker = Broker::query()->findOrFail($brokerId);
        $allowedApplies = $sourceType === BrokerCommission::SOURCE_SALE
            ? [Broker::APPLICABLE_SALES, Broker::APPLICABLE_BOTH]
            : [Broker::APPLICABLE_PURCHASES, Broker::APPLICABLE_BOTH];

        if (! in_array($broker->applicable_on, $allowedApplies, true)) {
            throw ValidationException::withMessages([
                'broker_id' => 'This broker is not configured for '.$sourceType.' deals.',
            ]);
        }

        $isNewBrokerOnDoc = ! $existing || (int) $existing->broker_id !== $broker->id || $existing->isCancelled();
        if ($isNewBrokerOnDoc && ! $broker->isActive()) {
            throw ValidationException::withMessages([
                'broker_id' => 'Select an active broker.',
            ]);
        }

        $type = ! empty($input['broker_commission_type']) ? (string) $input['broker_commission_type'] : $broker->commission_type;
        $rate = array_key_exists('broker_commission_rate', $input) && $input['broker_commission_rate'] !== null && $input['broker_commission_rate'] !== ''
            ? $input['broker_commission_rate']
            : $broker->default_commission_rate;

        $dealAmount = config('brokers.commission_basis', 'grand_total') === 'subtotal'
            ? (float) $doc->subtotal
            : max(0.0, (float) $doc->grand_total - (float) ($doc->freight_charges ?? 0) - (float) ($doc->other_charges ?? 0));
        $dealQty = (float) $doc->items()->sum('quantity');

        $calc = $this->calculator->calculate($dealAmount, $dealQty, $type, $rate);

        $doc->forceFill([
            'broker_id' => $broker->id,
            'broker_commission_type' => $calc['commission_type'],
            'broker_commission_rate' => $calc['commission_rate'],
            'broker_commission_amount' => $calc['commission_amount'],
        ])->save();

        if ((float) $calc['commission_rate'] > 0) {
            $broker->forceFill([
                'commission_type' => $calc['commission_type'],
                'default_commission_rate' => $calc['commission_rate'],
            ])->save();
        }

        $date = $sourceType === BrokerCommission::SOURCE_SALE
            ? ($doc->sale_date?->toDateString() ?? now()->toDateString())
            : ($doc->purchase_date?->toDateString() ?? now()->toDateString());

        if ($existing) {
            $paidAmount = round((float) $existing->paid_amount, 2);

            if ($existing->isConfirmed() && $paidAmount > 0.001 && (int) $existing->broker_id !== $broker->id) {
                throw ValidationException::withMessages([
                    'broker_id' => 'Cannot change broker because payments are already recorded against commission '.$existing->commission_number.'.',
                ]);
            }

            if ($existing->isConfirmed() && $calc['commission_amount'] + 0.001 < $paidAmount) {
                throw ValidationException::withMessages([
                    'broker_commission_rate' => 'New commission amount ('.number_format($calc['commission_amount'], 2).') cannot be less than already paid amount ('.number_format($paidAmount, 2).').',
                ]);
            }

            if ($existing->isConfirmed()) {
                $this->accounting->reverseCommission($existing->fresh(['broker', 'sale', 'purchase']), $userId, 'invoice_update');
            }

            $newDue = round(max(0, $calc['commission_amount'] - $paidAmount), 2);
            $paymentStatus = $this->paymentStatus($calc['commission_amount'], $paidAmount);

            $existing->update([
                'broker_id' => $broker->id,
                'party_id' => $doc->party_id,
                'commission_date' => $date,
                'deal_amount' => $calc['deal_amount'],
                'deal_quantity' => $calc['deal_quantity'],
                'commission_type' => $calc['commission_type'],
                'commission_rate' => $calc['commission_rate'],
                'commission_amount' => $calc['commission_amount'],
                'due_amount' => $newDue,
                'payment_status' => $paymentStatus,
                'status' => BrokerCommission::STATUS_CONFIRMED,
                'version' => (int) $existing->version + 1,
                'notes' => $input['notes'] ?? $existing->notes,
            ]);

            $entry = $this->accounting->postCommission($existing->fresh(['broker', 'sale', 'purchase']));
            $existing->forceFill(['journal_entry_id' => $entry?->id])->save();

            $this->audit($existing->id, 'updated', $userId, $calc);

            return $existing->fresh();
        }

        $commission = BrokerCommission::create([
            'commission_number' => BrokerCommission::generateNumber(),
            'broker_id' => $broker->id,
            'source_type' => $sourceType,
            $foreignKey => $doc->id,
            'party_id' => $doc->party_id,
            'commission_date' => $date,
            'deal_amount' => $calc['deal_amount'],
            'deal_quantity' => $calc['deal_quantity'],
            'commission_type' => $calc['commission_type'],
            'commission_rate' => $calc['commission_rate'],
            'commission_amount' => $calc['commission_amount'],
            'paid_amount' => 0,
            'due_amount' => $calc['commission_amount'],
            'payment_status' => $calc['commission_amount'] <= 0 ? BrokerCommission::PAYMENT_PAID : BrokerCommission::PAYMENT_UNPAID,
            'status' => BrokerCommission::STATUS_CONFIRMED,
            'version' => 1,
            'notes' => $doc->notes,
            'created_by' => $userId,
        ]);

        $entry = $this->accounting->postCommission($commission->fresh(['broker', 'sale', 'purchase']));
        $commission->forceFill(['journal_entry_id' => $entry?->id])->save();

        $this->audit($commission->id, 'created', $userId, $calc);

        return $commission->fresh();
    }

    public function syncAfterReturn(Sale|Purchase $doc, string $sourceType, ?int $userId): ?BrokerCommission
    {
        if (! config('brokers.adjust_commission_on_return', true) || ! $doc->broker_id || $doc->isCancelled()) {
            return null;
        }

        $foreignKey = $sourceType === BrokerCommission::SOURCE_SALE ? 'sale_id' : 'purchase_id';

        /** @var BrokerCommission|null $commission */
        $commission = BrokerCommission::query()
            ->where('source_type', $sourceType)
            ->where($foreignKey, $doc->id)
            ->where('status', BrokerCommission::STATUS_CONFIRMED)
            ->lockForUpdate()
            ->first();

        if (! $commission || $commission->commission_type !== Broker::COMMISSION_PERCENT) {
            return $commission;
        }

        $baseDeal = config('brokers.commission_basis', 'grand_total') === 'subtotal'
            ? (float) $doc->subtotal
            : (float) $doc->grand_total;
        $netDealAmount = round(max(0, $baseDeal - (float) ($doc->returned_amount ?? 0)), 2);

        $calc = $this->calculator->calculate(
            $netDealAmount,
            (float) $commission->deal_quantity,
            $commission->commission_type,
            $commission->commission_rate
        );

        $paidAmount = round((float) $commission->paid_amount, 2);
        $targetAmount = max($paidAmount, $calc['commission_amount']);

        if (abs($targetAmount - (float) $commission->commission_amount) < 0.01
            && abs($netDealAmount - (float) $commission->deal_amount) < 0.01) {
            return $commission;
        }

        $this->accounting->reverseCommission($commission->fresh(['broker', 'sale', 'purchase']), $userId, 'return_adjust');

        $newDue = round(max(0, $targetAmount - $paidAmount), 2);
        $commission->update([
            'deal_amount' => $netDealAmount,
            'commission_amount' => $targetAmount,
            'due_amount' => $newDue,
            'payment_status' => $this->paymentStatus($targetAmount, $paidAmount),
            'version' => (int) $commission->version + 1,
        ]);

        $entry = $this->accounting->postCommission($commission->fresh(['broker', 'sale', 'purchase']));
        $commission->forceFill(['journal_entry_id' => $entry?->id])->save();

        $doc->forceFill(['broker_commission_amount' => $targetAmount])->save();

        $this->audit($commission->id, 'return_adjusted', $userId, [
            'net_deal_amount' => $netDealAmount,
            'commission_amount' => $targetAmount,
        ]);

        return $commission->fresh();
    }

    public function paymentStatus(float $total, float $paid): string
    {
        $due = round($total - $paid, 2);

        if ($due <= 0) {
            return BrokerCommission::PAYMENT_PAID;
        }

        return $paid > 0 ? BrokerCommission::PAYMENT_PARTIAL : BrokerCommission::PAYMENT_UNPAID;
    }

    private function audit(int $commissionId, string $action, ?int $userId, array $changes): void
    {
        BrokerAuditLog::create([
            'auditable_type' => 'commission',
            'auditable_id' => $commissionId,
            'action' => $action,
            'user_id' => $userId,
            'changes' => $changes,
        ]);
    }
}
