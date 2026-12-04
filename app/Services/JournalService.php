<?php

namespace App\Services;

use App\Models\JournalEntry;
use App\Models\JournalLine;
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

            if ($accountId <= 0) {
                throw ValidationException::withMessages(['lines' => 'Every journal line needs an account.']);
            }
            if ($debit < 0 || $credit < 0 || ($debit > 0 && $credit > 0)) {
                throw ValidationException::withMessages(['lines' => 'Each line must be either a debit or a credit, never both.']);
            }
            if ($debit > 0 || $credit > 0) {
                $valid[] = [
                    'chart_account_id' => $accountId,
                    'debit' => $debit,
                    'credit' => $credit,
                    'description' => $line['description'] ?? null,
                ];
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
                $entry->lines()->create($line);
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
}
