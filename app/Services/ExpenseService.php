<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\Expense;
use App\Models\JournalEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Expense Management. Expenses are their own records AND post balanced journal
 * entries into the EXISTING accounting via JournalService (no duplicate
 * accounting). Cash/bank effect is applied once via CashAccountService; expenses
 * feed Profit & Loss once; cancelled expenses are excluded; edit/cancel reverse
 * previous effects (reversal entries; no deletion of posted accounting).
 */
class ExpenseService
{
    public const EXPENSE_ACCOUNT_CODE = '4100'; // Operating Expenses (expense type)
    public const FALLBACK_EXPENSE_ACCOUNT_CODE = '4000'; // Expenses

    public function __construct(private readonly JournalService $journals)
    {
    }

    public function create(array $data, ?int $userId): Expense
    {
        return DB::transaction(function () use ($data, $userId) {
            $expense = Expense::create([
                'expense_number' => $this->nextNumber(),
                'expense_date' => $data['expense_date'],
                'expense_category_id' => $data['expense_category_id'],
                'title' => $data['title'],
                'amount' => round((float) $data['amount'], 2),
                'payment_method' => $data['payment_method'],
                'account_id' => $data['account_id'],
                'reference_number' => $data['reference_number'] ?? null,
                'description' => $data['description'] ?? null,
                'attachment_path' => $data['attachment_path'] ?? null,
                'status' => Expense::STATUS_ACTIVE,
                'created_by' => $userId,
            ]);

            $entry = $this->postAccounting($expense);
            $expense->forceFill(['journal_entry_id' => $entry?->id])->save();

            $this->audit($expense, 'created', $userId, $data);

            return $expense->fresh();
        });
    }

    public function update(Expense $expense, array $data, ?int $userId): Expense
    {
        return DB::transaction(function () use ($expense, $data, $userId) {
            $before = $expense->only(['expense_date','expense_category_id','title','amount','payment_method','account_id','reference_number','description','status']);

            // reverse previous accounting effect, then repost from new values (no duplicate)
            $this->reverseAccounting($expense, $userId, 'update');

            $expense->update([
                'expense_date' => $data['expense_date'] ?? $expense->expense_date?->toDateString(),
                'expense_category_id' => $data['expense_category_id'] ?? $expense->expense_category_id,
                'title' => $data['title'] ?? $expense->title,
                'amount' => isset($data['amount']) ? round((float) $data['amount'], 2) : $expense->amount,
                'payment_method' => $data['payment_method'] ?? $expense->payment_method,
                'account_id' => $data['account_id'] ?? $expense->account_id,
                'reference_number' => $data['reference_number'] ?? $expense->reference_number,
                'description' => $data['description'] ?? $expense->description,
                'attachment_path' => $data['attachment_path'] ?? $expense->attachment_path,
                'status' => $expense->status,
            ]);

            $entry = $this->postAccounting($expense->fresh());
            $expense->forceFill(['journal_entry_id' => $entry?->id])->save();

            $this->audit($expense->fresh(), 'updated', $userId, ['before' => $before, 'after' => $data]);

            return $expense->fresh();
        });
    }

    public function cancel(Expense $expense, ?int $userId): Expense
    {
        return DB::transaction(function () use ($expense, $userId) {
            if ($expense->isCancelled()) {
                return $expense;
            }

            $this->reverseAccounting($expense, $userId, 'cancel');

            $expense->forceFill(['status' => Expense::STATUS_CANCELLED])->save();

            $this->audit($expense->fresh(), 'cancelled', $userId, []);

            return $expense->fresh();
        });
    }

    /** Post balanced journal: Dr Operating Expense / Cr Cash-or-Bank. */
    private function postAccounting(Expense $expense): ?JournalEntry
    {
        $expenseAccount = $this->expenseAccount();
        $cashAccount = $this->cashChartAccount($expense);

        if (! $expenseAccount || ! $cashAccount) {
            return null; // can't post; expense still recorded + cash effect via CashAccountService
        }

        return $this->journals->create([
            'entry_date' => $expense->expense_date?->toDateString() ?? now()->toDateString(),
            'description' => 'Expense '.$expense->expense_number.': '.$expense->title,
            'reference' => 'expense:'.$expense->id,
            'lines' => [
                ['chart_account_id' => $expenseAccount->id, 'debit' => (float) $expense->amount, 'credit' => 0, 'description' => 'Operating expense'],
                ['chart_account_id' => $cashAccount->id, 'debit' => 0, 'credit' => (float) $expense->amount, 'description' => 'Paid from '.($expense->payment_method === Expense::METHOD_BANK ? 'bank' : 'cash')],
            ],
        ], $expense->created_by);
    }

    /** Reverse a previously posted expense journal with a new balanced reversing entry. */
    private function reverseAccounting(Expense $expense, ?int $userId, string $reason): void
    {
        $expenseAccount = $this->expenseAccount();
        $cashAccount = $this->cashChartAccount($expense);

        if (! $expenseAccount || ! $cashAccount) return;

        $original = $expense->journal_entry_id ? JournalEntry::query()->find($expense->journal_entry_id) : null;
        if (! $original) return;

        // avoid duplicate reversal
        if (\App\Models\JournalEntry::query()->where('reference', 'expense_reversal:'.$original->id)->exists()) return;

        $this->journals->create([
            'entry_date' => now()->toDateString(),
            'description' => 'Reversal ('.$reason.') '.$expense->expense_number,
            'reference' => 'expense_reversal:'.$original->id,
            'lines' => [
                ['chart_account_id' => $cashAccount->id, 'debit' => (float) $expense->amount, 'credit' => 0, 'description' => 'Reverse cash'],
                ['chart_account_id' => $expenseAccount->id, 'debit' => 0, 'credit' => (float) $expense->amount, 'description' => 'Reverse expense'],
            ],
        ], $userId ?? $expense->created_by);
    }

    private function expenseAccount(): ?ChartOfAccount
    {
        return ChartOfAccount::query()->where('code', self::EXPENSE_ACCOUNT_CODE)->where('status', 'active')->first()
            ?? ChartOfAccount::query()->where('code', self::FALLBACK_EXPENSE_ACCOUNT_CODE)->where('status', 'active')->first()
            ?? ChartOfAccount::query()->where('account_type', 'expense')->where('status', 'active')->first();
    }

    /** Cash-or-bank chart account. Prefer account name match to the selected cash account. */
    private function cashChartAccount(Expense $expense): ?ChartOfAccount
    {
        $name = trim((string) ($expense->account?->account_name ?? ''));
        if ($name !== '') {
            $byName = ChartOfAccount::query()
                ->where('status', 'active')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->first();
            if ($byName) {
                return $byName;
            }
        }

        $type = $expense->payment_method === Expense::METHOD_BANK ? '1100' : '1000';

        return ChartOfAccount::query()->where('code', $type)->where('status', 'active')->first();
    }

    public function nextNumber(): string
    {
        $n = 1;
        while (Expense::query()->where('expense_number', sprintf('EXP-%05d', $n))->exists()) $n++;
        return sprintf('EXP-%05d', $n);
    }

    private function audit(Expense $expense, string $action, ?int $userId, array $changes): void
    {
        $expense->auditLogs()->create(['action' => $action, 'user_id' => $userId, 'changes' => $changes]);
    }

    /** Category-wise expense breakdown for P&L (active expenses, in period). */
    public function categoryTotals(string $from, string $to): array
    {
        return Expense::query()
            ->where('expenses.status', Expense::STATUS_ACTIVE)
            ->whereDate('expenses.expense_date', '>=', $from)->whereDate('expenses.expense_date', '<=', $to)
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->selectRaw('expense_categories.name as category, COALESCE(SUM(expenses.amount),0) total, COUNT(*) count')
            ->groupBy('expense_categories.name')->orderByRaw('total DESC')->get()
            ->map(fn ($r) => ['category' => $r->category, 'total' => round((float) $r->total, 2), 'count' => (int) $r->count])
            ->all();
    }

    public static function slug(string $name): string { return Str::slug($name); }
}
