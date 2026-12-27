<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAdjustment;
use App\Models\Party;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Basic double-entry journal. Every posted entry must have at least two lines
 * and equal debits and credits; unbalanced entries are rejected before any
 * row is written. Entries are immutable once posted.
 */
class JournalService
{
    public function create(array $data, ?int $userId): JournalEntry
    {
        $lines = $data['lines'] ?? [];
        $valid = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($lines as $line) {
            $debit = round((float) ($line['debit'] ?? 0), 2);
            $credit = round((float) ($line['credit'] ?? 0), 2);
            $accountId = (int) ($line['chart_account_id'] ?? 0);
            $partyId = ! empty($line['party_id']) ? (int) $line['party_id'] : null;
            $brokerId = ! empty($line['broker_id']) ? (int) $line['broker_id'] : null;

            if ($partyId && $accountId <= 0) {
                $party = Party::query()->find($partyId);
                if (! $party) {
                    throw ValidationException::withMessages(['lines' => 'Selected party was not found.']);
                }
                $controlCode = $party->party_type === Party::TYPE_SUPPLIER ? '1300' : '1200';
                $controlAccount = ChartOfAccount::query()->where('code', $controlCode)->first()
                    ?? ChartOfAccount::query()->whereIn('code', ['1200', '1300'])->first();
                $accountId = (int) ($controlAccount?->id ?? 0);
            }

            if ($brokerId && $accountId <= 0) {
                $broker = \App\Models\Broker::query()->find($brokerId);
                if (! $broker) {
                    throw ValidationException::withMessages(['lines' => 'Selected broker was not found.']);
                }
                $controlAccount = ChartOfAccount::query()->where('code', '1310')->first()
                    ?? ChartOfAccount::query()->whereIn('code', ['1300', '1200'])->first();
                $accountId = (int) ($controlAccount?->id ?? 0);
            }

            if ($accountId <= 0) {
                throw ValidationException::withMessages(['lines' => 'Every journal line needs an account or party.']);
            }
            if ($debit < 0 || $credit < 0 || ($debit > 0 && $credit > 0)) {
                throw ValidationException::withMessages(['lines' => 'Each line must be either a debit or a credit, never both.']);
            }
            if ($debit > 0 || $credit > 0) {
                $row = [
                    'chart_account_id' => $accountId,
                    'debit' => $debit,
                    'credit' => $credit,
                    'description' => $line['description'] ?? null,
                ];
                if ($partyId !== null) {
                    $row['party_id'] = $partyId;
                }
                if ($brokerId !== null) {
                    $row['broker_id'] = $brokerId;
                }
                $valid[] = $row;
                $totalDebit += $debit;
                $totalCredit += $credit;
            }
        }

        if (count($valid) < 2) {
            throw ValidationException::withMessages(['lines' => 'A journal entry needs at least two lines.']);
        }

        if (abs($totalDebit - $totalCredit) > 0.01 || $totalDebit <= 0) {
            throw ValidationException::withMessages([
                'lines' => 'Debits ('.number_format($totalDebit, 2).') must equal credits ('.number_format($totalCredit, 2).').',
            ]);
        }

        return DB::transaction(function () use ($data, $valid, $userId) {
            $number = 1;
            while (JournalEntry::query()->where('entry_number', sprintf('JRN-%05d', $number))->exists()) {
                $number++;
            }

            $entry = JournalEntry::create([
                'entry_number' => sprintf('JRN-%05d', $number),
                'entry_date' => $data['entry_date'],
                'description' => $data['description'],
                'reference' => $data['reference'] ?? null,
                'user_id' => $userId,
                'status' => 'posted',
            ]);

            foreach ($valid as $line) {
                $lineBrokerId = $line['broker_id'] ?? null;
                unset($line['broker_id']);
                $entry->lines()->create($line);

                if ($lineBrokerId !== null) {
                    $isDebit = (float) $line['debit'] > 0;
                    \App\Models\BrokerLedgerAdjustment::create([
                        'broker_id' => (int) $lineBrokerId,
                        'direction' => $isDebit ? 'decrease' : 'increase',
                        'amount' => $isDebit ? $line['debit'] : $line['credit'],
                        'adjustment_date' => $data['entry_date'],
                        'reason' => trim((string) ($line['description'] ?? '')) ?: $data['description'],
                        'reference' => $entry->entry_number,
                        'journal_entry_id' => $entry->id,
                        'user_id' => $userId,
                    ]);
                }

                if (! empty($line['party_id'])) {
                    $party = Party::query()->find((int) $line['party_id']);
                    if ($party) {
                        $isSupplier = $party->party_type === Party::TYPE_SUPPLIER
                            || ($party->party_type === Party::TYPE_BOTH && (float) $party->opening_payable > (float) $party->opening_receivable);
                        $book = $isSupplier ? LedgerService::BOOK_PAYABLE : LedgerService::BOOK_RECEIVABLE;
                        $isDebit = (float) $line['debit'] > 0;
                        $direction = $isSupplier
                            ? ($isDebit ? 'decrease' : 'increase')
                            : ($isDebit ? 'increase' : 'decrease');

                        LedgerAdjustment::create([
                            'party_id' => $party->id,
                            'book' => $book,
                            'direction' => $direction,
                            'amount' => $isDebit ? $line['debit'] : $line['credit'],
                            'adjustment_date' => $data['entry_date'],
                            'reason' => trim((string) ($line['description'] ?? '')) ?: $data['description'],
                            'reference' => $entry->entry_number,
                            'user_id' => $userId,
                        ]);
                    }
                }
            }

            return $entry;
        });
    }

    public function totals(): array
    {
        $debit = (float) JournalLine::query()->sum('debit');
        $credit = (float) JournalLine::query()->sum('credit');

        return [
            'debit' => round($debit, 2),
            'credit' => round($credit, 2),
            'balanced' => abs($debit - $credit) < 0.01,
        ];
    }

    public function accountBalance(int $accountId): float
    {
        $debit = (float) JournalLine::query()->where('chart_account_id', $accountId)->sum('debit');
        $credit = (float) JournalLine::query()->where('chart_account_id', $accountId)->sum('credit');

        return round($debit - $credit, 2);
    }

    /**
     * Trial Balance across all Chart of Accounts from posted journal lines,
     * optionally filtered by entry_date range.
     */
    public function trialBalance(?string $from = null, ?string $to = null): array
    {
        $lineAgg = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.status', 'posted')
            ->when($from, fn ($q) => $q->whereDate('journal_entries.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('journal_entries.entry_date', '<=', $to))
            ->groupBy('journal_lines.chart_account_id')
            ->selectRaw('journal_lines.chart_account_id, COALESCE(SUM(journal_lines.debit), 0) AS total_debit, COALESCE(SUM(journal_lines.credit), 0) AS total_credit')
            ->get()
            ->keyBy('chart_account_id');

        $accounts = ChartOfAccount::query()->orderBy('code')->get();

        $rows = $accounts->map(function (ChartOfAccount $account) use ($lineAgg) {
            $agg = $lineAgg->get($account->id);
            $debit = round((float) ($agg->total_debit ?? 0), 2);
            $credit = round((float) ($agg->total_credit ?? 0), 2);
            $net = round($debit - $credit, 2);

            return [
                'account' => $account,
                'code' => $account->code,
                'name' => $account->name,
                'type' => ucfirst($account->account_type),
                'debit' => $debit,
                'credit' => $credit,
                'debit_balance' => $net > 0 ? $net : 0.0,
                'credit_balance' => $net < 0 ? abs($net) : 0.0,
            ];
        });

        $totalDebit = round((float) $rows->sum('debit'), 2);
        $totalCredit = round((float) $rows->sum('credit'), 2);
        $totalDebitBalance = round((float) $rows->sum('debit_balance'), 2);
        $totalCreditBalance = round((float) $rows->sum('credit_balance'), 2);

        return [
            'rows' => $rows,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'total_debit_balance' => $totalDebitBalance,
            'total_credit_balance' => $totalCreditBalance,
            'balanced' => abs($totalDebitBalance - $totalCreditBalance) < 0.01,
        ];
    }
}
