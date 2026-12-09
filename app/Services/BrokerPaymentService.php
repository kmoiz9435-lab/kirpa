<?php

namespace App\Services;

use App\Models\Broker;
use App\Models\BrokerAuditLog;
use App\Models\BrokerCommission;
use App\Models\BrokerPayment;
use App\Models\BrokerPaymentAllocation;
use App\Models\CashAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records broker commission payouts against Cash/Bank accounts, updates linked
 * commission balances, and posts balanced accounting entries.
 */
class BrokerPaymentService
{
    public function __construct(
        private readonly CashAccountService $accounts,
        private readonly BrokerAccountingService $accounting,
        private readonly BrokerCommissionService $commissions,
        private readonly BrokerLedgerService $ledger,
    ) {
    }

    public function pay(array $data, ?int $userId): BrokerPayment
    {
        $account = CashAccount::query()->findOrFail((int) $data['account_id']);
        $amount = round((float) $data['amount'], 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
        }

        $this->accounts->assertCanDebit($account, $amount);

        $openingAmount = round(max(0, (float) ($data['opening_amount'] ?? 0)), 2);
        $commissionAllocations = [];
        foreach (($data['allocations'] ?? []) as $commissionId => $allocated) {
            $allocated = round((float) $allocated, 2);
            if ($allocated > 0) {
                $commissionAllocations[(int) $commissionId] = $allocated;
            }
        }

        $totalAllocated = round($openingAmount + array_sum($commissionAllocations), 2);
        if ($totalAllocated <= 0) {
            throw ValidationException::withMessages([
                'allocations' => 'Allocate payment to at least one commission or opening balance.',
            ]);
        }

        if (abs($totalAllocated - $amount) > 0.01) {
            throw ValidationException::withMessages([
                'allocations' => 'Allocated amounts ('.number_format($totalAllocated, 2).') must equal the total amount paid ('.number_format($amount, 2).').',
            ]);
        }

        return DB::transaction(function () use ($data, $account, $amount, $openingAmount, $commissionAllocations, $userId) {
            $broker = Broker::query()->whereKey((int) $data['broker_id'])->lockForUpdate()->firstOrFail();

            if ($openingAmount > 0) {
                $remainingOpening = $this->ledger->remainingOpeningPayable($broker);
                if ($openingAmount > $remainingOpening + 0.001) {
                    throw ValidationException::withMessages([
                        'opening_amount' => 'Opening balance payment exceeds remaining opening payable ('.number_format($remainingOpening, 2).').',
                    ]);
                }
            }

            $payment = BrokerPayment::create([
                'transaction_number' => BrokerPayment::generateNumber(),
                'broker_id' => $broker->id,
                'account_id' => $account->id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => BrokerPayment::STATUS_COMPLETED,
                'created_by' => $userId,
            ]);

            if ($openingAmount > 0) {
                BrokerPaymentAllocation::create([
                    'broker_payment_id' => $payment->id,
                    'broker_commission_id' => null,
                    'allocation_type' => BrokerPaymentAllocation::TYPE_OPENING,
                    'amount' => $openingAmount,
                ]);
            }

            foreach ($commissionAllocations as $commissionId => $allocated) {
                $commission = BrokerCommission::query()->whereKey($commissionId)->lockForUpdate()->firstOrFail();

                if ((int) $commission->broker_id !== (int) $broker->id || $commission->isCancelled()) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Commission '.$commission->commission_number.' does not belong to the selected active broker.',
                    ]);
                }

                $outstanding = round((float) $commission->commission_amount - (float) $commission->paid_amount, 2);
                if ($allocated > $outstanding + 0.001) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Payment on commission '.$commission->commission_number.' exceeds its outstanding balance ('.number_format($outstanding, 2).').',
                    ]);
                }

                $newPaid = round((float) $commission->paid_amount + $allocated, 2);
                $commission->update([
                    'paid_amount' => $newPaid,
                    'due_amount' => round(max(0, (float) $commission->commission_amount - $newPaid), 2),
                    'payment_status' => $this->commissions->paymentStatus((float) $commission->commission_amount, $newPaid),
                ]);

                BrokerPaymentAllocation::create([
                    'broker_payment_id' => $payment->id,
                    'broker_commission_id' => $commission->id,
                    'allocation_type' => BrokerPaymentAllocation::TYPE_COMMISSION,
                    'amount' => $allocated,
                ]);
            }

            $entry = $this->accounting->postPayment($payment->fresh(['broker', 'account']));
            $payment->forceFill(['journal_entry_id' => $entry?->id])->save();

            BrokerAuditLog::create([
                'auditable_type' => 'payment',
                'auditable_id' => $payment->id,
                'action' => 'created',
                'user_id' => $userId,
                'changes' => [
                    'broker_id' => $broker->id,
                    'amount' => $amount,
                    'opening_amount' => $openingAmount,
                    'allocations' => $commissionAllocations,
                ],
            ]);

            return $payment->fresh(['broker', 'account', 'allocations.commission']);
        });
    }

    public function cancel(BrokerPayment $payment, ?int $userId): BrokerPayment
    {
        return DB::transaction(function () use ($payment, $userId) {
            $payment = BrokerPayment::query()->with('allocations')->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->isCancelled()) {
                return $payment;
            }

            foreach ($payment->allocations as $allocation) {
                if ($allocation->broker_commission_id) {
                    $commission = BrokerCommission::query()->whereKey($allocation->broker_commission_id)->lockForUpdate()->first();
                    if ($commission && $commission->isConfirmed()) {
                        $newPaid = round(max(0, (float) $commission->paid_amount - (float) $allocation->amount), 2);
                        $commission->update([
                            'paid_amount' => $newPaid,
                            'due_amount' => round(max(0, (float) $commission->commission_amount - $newPaid), 2),
                            'payment_status' => $this->commissions->paymentStatus((float) $commission->commission_amount, $newPaid),
                        ]);
                    }
                }
            }

            $payment->update(['status' => BrokerPayment::STATUS_CANCELLED]);

            $this->accounting->reversePayment($payment, $userId, 'cancel');

            BrokerAuditLog::create([
                'auditable_type' => 'payment',
                'auditable_id' => $payment->id,
                'action' => 'cancelled',
                'user_id' => $userId,
                'changes' => [],
            ]);

            return $payment->fresh();
        });
    }
}
