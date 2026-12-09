<?php

namespace App\Services;

use App\Models\Broker;
use App\Models\BrokerAuditLog;
use App\Models\BrokerCommission;
use App\Models\BrokerLedgerAdjustment;
use App\Models\BrokerPayment;
use App\Models\BrokerPaymentAllocation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Derives broker payable balances and chronological running-balance statements
 * directly from real commissions, payouts, opening balances, and adjustments.
 */
class BrokerLedgerService
{
    public function __construct(private readonly BrokerAccountingService $accounting)
    {
    }

    public function labels(): array
    {
        return [
            'opening' => 'Opening Payable',
            'commission_sale' => 'Sale Commission',
            'commission_purchase' => 'Purchase Commission',
            'commission_manual' => 'Manual Commission',
            'payment' => 'Commission Payout',
            'adjustment' => 'Manual Adjustment',
        ];
    }

    public function remainingOpeningPayable(Broker $broker): float
    {
        if (! Schema::hasTable('broker_payment_allocations') || ! Schema::hasTable('broker_payments')) {
            return round((float) $broker->opening_payable, 2);
        }

        $paidOpening = (float) BrokerPaymentAllocation::query()
            ->whereNull('broker_commission_id')
            ->where('allocation_type', BrokerPaymentAllocation::TYPE_OPENING)
            ->whereHas('payment', fn ($q) => $q->where('broker_id', $broker->id)->where('status', BrokerPayment::STATUS_COMPLETED))
            ->sum('amount');

        return round(max(0, (float) $broker->opening_payable - $paidOpening), 2);
    }

    public function summary(Broker $broker): array
    {
        $openingPayable = round((float) $broker->opening_payable, 2);
        $openingDue = $this->remainingOpeningPayable($broker);
        $openingPaid = round(max(0, $openingPayable - $openingDue), 2);

        $salesDeals = (float) BrokerCommission::query()
            ->confirmed()
            ->where('broker_id', $broker->id)
            ->where('source_type', BrokerCommission::SOURCE_SALE)
            ->sum('deal_amount');

        $purchaseDeals = (float) BrokerCommission::query()
            ->confirmed()
            ->where('broker_id', $broker->id)
            ->where('source_type', BrokerCommission::SOURCE_PURCHASE)
            ->sum('deal_amount');

        $commTotals = BrokerCommission::query()
            ->confirmed()
            ->where('broker_id', $broker->id)
            ->selectRaw('COUNT(*) AS count, COALESCE(SUM(commission_amount), 0) AS total, COALESCE(SUM(paid_amount), 0) AS paid, COALESCE(SUM(due_amount), 0) AS due')
            ->first();

        $totalCommission = round((float) ($commTotals->total ?? 0), 2);
        $totalPaid = round((float) BrokerPayment::query()
            ->completed()
            ->where('broker_id', $broker->id)
            ->sum('amount'), 2);

        $adjustments = BrokerLedgerAdjustment::query()
            ->where('broker_id', $broker->id)
            ->get()
            ->sum(fn (BrokerLedgerAdjustment $a) => ($a->direction === BrokerLedgerAdjustment::DIRECTION_INCREASE ? 1 : -1) * (float) $a->amount);

        $netAdjustments = round((float) $adjustments, 2);
        $currentPayable = round($openingPayable + $totalCommission + $netAdjustments - $totalPaid, 2);

        return [
            'opening_payable' => $openingPayable,
            'opening_paid' => $openingPaid,
            'opening_due' => $openingDue,
            'total_sales_deals' => round($salesDeals, 2),
            'total_purchase_deals' => round($purchaseDeals, 2),
            'total_deal_volume' => round($salesDeals + $purchaseDeals, 2),
            'commission_count' => (int) ($commTotals->count ?? 0),
            'total_commission' => $totalCommission,
            'total_paid' => $totalPaid,
            'total_adjustments' => $netAdjustments,
            'current_payable' => $currentPayable,
        ];
    }

    public function transactions(
        Broker $broker,
        ?string $from = null,
        ?string $to = null,
        ?string $type = null,
        ?string $search = null
    ): Collection {
        $rows = collect();

        if ((float) $broker->opening_payable != 0) {
            $rows->push($this->row(
                $broker,
                'opening',
                '0000-00-00',
                $broker->created_at?->format('Y-m-d'),
                'Opening payable balance',
                0,
                (float) $broker->opening_payable,
                'Opening balance'
            ));
        }

        $commissions = BrokerCommission::query()
            ->with(['sale', 'purchase', 'party'])
            ->confirmed()
            ->where('broker_id', $broker->id)
            ->get();

        foreach ($commissions as $commission) {
            $txType = 'commission_'.$commission->source_type;
            $invoiceRef = $commission->sourceInvoiceNumber();
            $partyText = $commission->party ? ' · '.$commission->party->party_name : '';

            $rows->push($this->row(
                $broker,
                $txType,
                $commission->commission_date?->format('Y-m-d'),
                $commission->commission_date?->format('Y-m-d'),
                $commission->sourceLabel().' commission '.$commission->commission_number.' ('.$invoiceRef.$partyText.')',
                0,
                (float) $commission->commission_amount,
                $invoiceRef,
                $commission->id
            ));
        }

        $payments = BrokerPayment::query()
            ->with('account')
            ->completed()
            ->where('broker_id', $broker->id)
            ->get();

        foreach ($payments as $payment) {
            $rows->push($this->row(
                $broker,
                'payment',
                $payment->payment_date?->format('Y-m-d'),
                $payment->payment_date?->format('Y-m-d'),
                'Commission payout '.$payment->transaction_number.' via '.($payment->account?->account_name ?? ucfirst($payment->method)),
                (float) $payment->amount,
                0,
                $payment->reference ?: $payment->transaction_number,
                $payment->id
            ));
        }

        $adjustments = BrokerLedgerAdjustment::query()
            ->where('broker_id', $broker->id)
            ->get();

        foreach ($adjustments as $adj) {
            $isIncrease = $adj->direction === BrokerLedgerAdjustment::DIRECTION_INCREASE;
            $rows->push($this->row(
                $broker,
                'adjustment',
                $adj->adjustment_date?->format('Y-m-d'),
                $adj->adjustment_date?->format('Y-m-d'),
                'Manual adjustment: '.$adj->reason,
                $isIncrease ? 0 : (float) $adj->amount,
                $isIncrease ? (float) $adj->amount : 0,
                $adj->reference ?: 'BADJ-'.$adj->id,
                $adj->id
            ));
        }

        $rows = $rows->sortBy(function (array $row) {
            return [$row['date_key'], $row['type'] === 'opening' ? 0 : 1, $row['id'], $row['description']];
        })->values();

        $balance = 0.0;
        $rows = $rows->map(function (array $row) use (&$balance) {
            $balance += $row['credit'] - $row['debit'];
            $row['running_balance'] = round($balance, 2);

            return $row;
        });

        return $rows->filter(function (array $row) use ($from, $to, $type, $search) {
            if ($from && $row['date_key'] !== '0000-00-00' && $row['date_key'] < $from) {
                return false;
            }
            if ($to && $row['date_key'] > $to) {
                return false;
            }
            if ($type && $row['type'] !== $type) {
                return false;
            }
            if ($search && stripos($row['description'].' '.$row['transaction_id'].' '.$row['reference'], $search) === false) {
                return false;
            }

            return true;
        })->values();
    }

    public function statement(Broker $broker, ?string $from, ?string $to): array
    {
        $all = $this->transactions($broker);

        $opening = 0.0;
        foreach ($all as $row) {
            if ($from && $row['date_key'] !== '0000-00-00' && $row['date_key'] >= $from) {
                continue;
            }
            if ($to && $row['date_key'] > $to) {
                continue;
            }
            $opening += $row['credit'] - $row['debit'];
        }

        $rows = $all->filter(function (array $row) use ($from, $to) {
            if ($from && $row['date_key'] === '0000-00-00') {
                return false;
            }
            if ($from && $row['date_key'] < $from) {
                return false;
            }
            if ($to && $row['date_key'] > $to) {
                return false;
            }

            return true;
        })->values();

        $totalDebit = (float) $rows->sum('debit');
        $totalCredit = (float) $rows->sum('credit');
        $closing = round($opening + $totalCredit - $totalDebit, 2);

        return [
            'rows' => $rows,
            'opening' => round($opening, 2),
            'total_debit' => round($totalDebit, 2),
            'total_credit' => round($totalCredit, 2),
            'closing' => $closing,
        ];
    }

    public function createAdjustment(Broker $broker, array $data, ?int $userId): BrokerLedgerAdjustment
    {
        return DB::transaction(function () use ($broker, $data, $userId) {
            $adjustment = BrokerLedgerAdjustment::create([
                'broker_id' => $broker->id,
                'direction' => $data['direction'],
                'amount' => round((float) $data['amount'], 2),
                'adjustment_date' => $data['adjustment_date'],
                'reason' => $data['reason'],
                'reference' => $data['reference'] ?? null,
                'user_id' => $userId,
            ]);

            $entry = $this->accounting->postAdjustment($adjustment->fresh('broker'));
            $adjustment->forceFill(['journal_entry_id' => $entry?->id])->save();

            BrokerAuditLog::create([
                'auditable_type' => 'adjustment',
                'auditable_id' => $adjustment->id,
                'action' => 'created',
                'user_id' => $userId,
                'changes' => $adjustment->only(['broker_id', 'direction', 'amount', 'reason']),
            ]);

            return $adjustment->fresh();
        });
    }

    public function totalOutstandingPayable(): float
    {
        if (! Schema::hasTable('brokers') || ! Schema::hasTable('broker_commissions') || ! Schema::hasTable('broker_payments')) {
            return 0.0;
        }

        $opening = (float) Broker::query()->sum('opening_payable');
        $commissions = (float) BrokerCommission::query()->confirmed()->sum('commission_amount');
        $paid = (float) BrokerPayment::query()->completed()->sum('amount');

        $adjustments = 0.0;
        if (Schema::hasTable('broker_ledger_adjustments')) {
            $adjustments = (float) DB::table('broker_ledger_adjustments')
                ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'increase' THEN amount ELSE -amount END), 0) AS delta")
                ->value('delta');
        }

        return round($opening + $commissions + $adjustments - $paid, 2);
    }

    private function row(
        Broker $broker,
        string $type,
        ?string $dateKey,
        ?string $displayDate,
        string $description,
        float $debit,
        float $credit,
        ?string $reference,
        ?int $id = null
    ): array {
        return [
            'broker_id' => $broker->id,
            'type' => $type,
            'date_key' => $dateKey ?: '0000-00-00',
            'date' => $displayDate ?: $dateKey ?: '—',
            'transaction_id' => strtoupper(substr($type, 0, 3)).'-'.($id ?? 'OPEN'),
            'description' => $description,
            'debit' => round($debit, 2),
            'credit' => round($credit, 2),
            'reference' => $reference,
            'id' => $id ?? 0,
        ];
    }
}
