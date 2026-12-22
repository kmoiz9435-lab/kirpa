<?php

namespace App\Services;

use App\Models\BrokerCommission;
use App\Models\BrokerLedgerAdjustment;
use App\Models\BrokerPayment;
use App\Models\CashAccount;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use Illuminate\Support\Str;

/**
 * Posts balanced double-entry journals for Broker commissions, payouts,
 * adjustments, and reversals through the existing JournalService.
 */
class BrokerAccountingService
{
    public const CODE_CASH = '1000';
    public const CODE_BANK = '1100';
    public const CODE_BROKER_PAYABLE = '1310';
    public const CODE_BROKER_EXPENSE = '4200';

    public function __construct(private readonly JournalService $journals)
    {
    }

    public function postCommission(BrokerCommission $commission): ?JournalEntry
    {
        if ((float) $commission->commission_amount <= 0) {
            return null;
        }

        $reference = sprintf('broker_commission:%d:v%d', $commission->id, $commission->version);
        if ($existing = JournalEntry::query()->where('reference', $reference)->first()) {
            return $existing;
        }

        $expense = $this->account(self::CODE_BROKER_EXPENSE);
        $payable = $this->account(self::CODE_BROKER_PAYABLE);

        if (! $expense || ! $payable) {
            return null;
        }

        return $this->journals->create([
            'entry_date' => $commission->commission_date?->toDateString() ?? now()->toDateString(),
            'description' => 'Broker commission '.$commission->commission_number.' ('.($commission->broker?->broker_name ?? 'Broker').')',
            'reference' => $reference,
            'lines' => [
                [
                    'chart_account_id' => $expense->id,
                    'debit' => (float) $commission->commission_amount,
                    'credit' => 0,
                    'description' => 'Commission expense on '.$commission->sourceLabel().' '.$commission->sourceInvoiceNumber(),
                ],
                [
                    'chart_account_id' => $payable->id,
                    'debit' => 0,
                    'credit' => (float) $commission->commission_amount,
                    'description' => 'Broker commission payable',
                ],
            ],
        ], $commission->created_by);
    }

    public function reverseCommission(BrokerCommission $commission, ?int $userId, string $reason = 'cancel'): ?JournalEntry
    {
        if (! $commission->journal_entry_id || (float) $commission->commission_amount <= 0) {
            return null;
        }

        $reference = sprintf('broker_commission_reversal:%d:v%d', $commission->id, $commission->version);
        if ($existing = JournalEntry::query()->where('reference', $reference)->first()) {
            return $existing;
        }

        $original = JournalEntry::with('lines')->find($commission->journal_entry_id);
        if (! $original || $original->lines->count() < 2) {
            return null;
        }

        return $this->reverseEntry(
            $original,
            $reference,
            'Reversal ('.$reason.') '.$commission->commission_number,
            $userId ?? $commission->created_by
        );
    }

    public function postPayment(BrokerPayment $payment): ?JournalEntry
    {
        if ((float) $payment->amount <= 0) {
            return null;
        }

        $reference = 'broker_payment:'.$payment->id;
        if ($existing = JournalEntry::query()->where('reference', $reference)->first()) {
            return $existing;
        }

        $payable = $this->account(self::CODE_BROKER_PAYABLE);
        $cashAccount = $this->cashChartAccount($payment->account);

        if (! $payable || ! $cashAccount) {
            return null;
        }

        return $this->journals->create([
            'entry_date' => $payment->payment_date?->toDateString() ?? now()->toDateString(),
            'description' => 'Broker payment '.$payment->transaction_number.' to '.($payment->broker?->broker_name ?? 'Broker'),
            'reference' => $reference,
            'lines' => [
                [
                    'chart_account_id' => $payable->id,
                    'debit' => (float) $payment->amount,
                    'credit' => 0,
                    'description' => 'Settle broker commission payable',
                ],
                [
                    'chart_account_id' => $cashAccount->id,
                    'debit' => 0,
                    'credit' => (float) $payment->amount,
                    'description' => 'Paid from '.($payment->account?->account_name ?? 'Cash/Bank'),
                ],
            ],
        ], $payment->created_by);
    }

    public function reversePayment(BrokerPayment $payment, ?int $userId, string $reason = 'cancel'): ?JournalEntry
    {
        if (! $payment->journal_entry_id) {
            return null;
        }

        $reference = 'broker_payment_reversal:'.$payment->id;
        if ($existing = JournalEntry::query()->where('reference', $reference)->first()) {
            return $existing;
        }

        $original = JournalEntry::with('lines')->find($payment->journal_entry_id);
        if (! $original || $original->lines->count() < 2) {
            return null;
        }

        return $this->reverseEntry(
            $original,
            $reference,
            'Reversal ('.$reason.') '.$payment->transaction_number,
            $userId ?? $payment->created_by
        );
    }

    public function postAdjustment(BrokerLedgerAdjustment $adjustment): ?JournalEntry
    {
        if ((float) $adjustment->amount <= 0) {
            return null;
        }

        $reference = 'broker_adjustment:'.$adjustment->id;
        if ($existing = JournalEntry::query()->where('reference', $reference)->first()) {
            return $existing;
        }

        $expense = $this->account(self::CODE_BROKER_EXPENSE);
        $payable = $this->account(self::CODE_BROKER_PAYABLE);

        if (! $expense || ! $payable) {
            return null;
        }

        $isIncrease = $adjustment->direction === BrokerLedgerAdjustment::DIRECTION_INCREASE;
        $debitAccount = $isIncrease ? $expense : $payable;
        $creditAccount = $isIncrease ? $payable : $expense;

        return $this->journals->create([
            'entry_date' => $adjustment->adjustment_date?->toDateString() ?? now()->toDateString(),
            'description' => 'Broker ledger adjustment: '.$adjustment->reason,
            'reference' => $reference,
            'lines' => [
                [
                    'chart_account_id' => $debitAccount->id,
                    'debit' => (float) $adjustment->amount,
                    'credit' => 0,
                    'description' => $adjustment->reason,
                ],
                [
                    'chart_account_id' => $creditAccount->id,
                    'debit' => 0,
                    'credit' => (float) $adjustment->amount,
                    'description' => $adjustment->reason,
                ],
            ],
        ], $adjustment->user_id);
    }

    private function reverseEntry(JournalEntry $original, string $reference, string $description, ?int $userId): JournalEntry
    {
        $lines = $original->lines->map(fn ($line) => [
            'chart_account_id' => $line->chart_account_id,
            'debit' => (float) $line->credit,
            'credit' => (float) $line->debit,
            'description' => Str::limit('Reversal: '.$line->description, 195, ''),
        ])->all();

        return $this->journals->create([
            'entry_date' => now()->toDateString(),
            'description' => $description,
            'reference' => $reference,
            'lines' => $lines,
        ], $userId);
    }

    private function account(string $code): ?ChartOfAccount
    {
        return ChartOfAccount::query()->where('code', $code)->where('status', 'active')->first();
    }

    private function cashChartAccount(?CashAccount $account): ?ChartOfAccount
    {
        $name = trim((string) ($account?->account_name ?? ''));
        if ($name !== '') {
            $byName = ChartOfAccount::query()
                ->where('status', 'active')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->first();
            if ($byName) {
                return $byName;
            }
        }

        $code = $account?->account_type === CashAccount::TYPE_BANK ? self::CODE_BANK : self::CODE_CASH;

        return $this->account($code);
    }
}
