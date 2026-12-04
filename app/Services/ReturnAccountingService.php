<?php

namespace App\Services;

use App\Models\CashAccount;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\PurchaseReturn;
use App\Models\SaleReturn;

/**
 * All return postings go through the single existing JournalService. Every
 * entry is balanced and carries a stable reference so reversals and reports can
 * recognise it exactly once. No second accounting ledger is introduced.
 */
class ReturnAccountingService
{
    public const CODE_CASH = '1000';
    public const CODE_BANK = '1100';
    public const CODE_RECEIVABLE = '1200';
    public const CODE_PAYABLE = '1300';
    public const CODE_INVENTORY = '1400';
    public const CODE_SALES_RETURNS = '2100';
    public const CODE_PURCHASE_RETURNS = '3100';
    public const CODE_COGS = '3200';

    public function __construct(private readonly JournalService $journals)
    {
    }

    public function postSaleReturn(SaleReturn $return): ?JournalEntry
    {
        $debitAccount = $this->account(self::CODE_SALES_RETURNS);
        $creditAccount = $return->isRefund()
            ? $this->cashAccount($return->account)
            : $this->account(self::CODE_RECEIVABLE);

        if (! $debitAccount || ! $creditAccount || (float) $return->return_amount <= 0) {
            return null;
        }

        return $this->journals->create([
            'entry_date' => $return->return_date?->toDateString() ?? now()->toDateString(),
            'description' => 'Sales return '.$return->return_number.' against '.$return->sale?->invoice_number,
            'reference' => $this->reference('sale_return', $return),
            'lines' => [
                [
                    'chart_account_id' => $debitAccount->id,
                    'debit' => (float) $return->return_amount,
                    'credit' => 0,
                    'description' => 'Sales returns (contra revenue)',
                ],
                [
                    'chart_account_id' => $creditAccount->id,
                    'debit' => 0,
                    'credit' => (float) $return->return_amount,
                    'description' => $return->isRefund()
                        ? 'Refund from '.strtolower($return->settlementLabel())
                        : 'Credit against customer receivable',
                ],
            ],
        ], $return->approved_by ?: $return->created_by);
    }

    public function postSaleInventoryReversal(SaleReturn $return): ?JournalEntry
    {
        $inventory = $this->account(self::CODE_INVENTORY);
        $cogs = $this->account(self::CODE_COGS);

        if (! $inventory || ! $cogs || (float) $return->inventory_cost <= 0) {
            return null;
        }

        return $this->journals->create([
            'entry_date' => $return->return_date?->toDateString() ?? now()->toDateString(),
            'description' => 'Inventory and COGS reversal for sales return '.$return->return_number,
            'reference' => $this->reference('sale_return_inventory', $return),
            'lines' => [
                [
                    'chart_account_id' => $inventory->id,
                    'debit' => (float) $return->inventory_cost,
                    'credit' => 0,
                    'description' => 'Returned goods received into inventory',
                ],
                [
                    'chart_account_id' => $cogs->id,
                    'debit' => 0,
                    'credit' => (float) $return->inventory_cost,
                    'description' => 'COGS reversal at weighted-average cost',
                ],
            ],
        ], $return->approved_by ?: $return->created_by);
    }

    public function postPurchaseReturn(PurchaseReturn $return): ?JournalEntry
    {
        $debitAccount = $return->isRefund()
            ? $this->cashAccount($return->account)
            : $this->account(self::CODE_PAYABLE);
        $creditAccount = $this->account(self::CODE_INVENTORY);

        if (! $debitAccount || ! $creditAccount || (float) $return->return_amount <= 0) {
            return null;
        }

        return $this->journals->create([
            'entry_date' => $return->return_date?->toDateString() ?? now()->toDateString(),
            'description' => 'Purchase return '.$return->return_number.' against '.$return->purchase?->invoice_number,
            'reference' => $this->reference('purchase_return', $return),
            'lines' => [
                [
                    'chart_account_id' => $debitAccount->id,
                    'debit' => (float) $return->return_amount,
                    'credit' => 0,
                    'description' => $return->isRefund()
                        ? 'Supplier refund received'
                        : 'Debit supplier payable / credit balance',
                ],
                [
                    'chart_account_id' => $creditAccount->id,
                    'debit' => 0,
                    'credit' => (float) $return->return_amount,
                    'description' => 'Inventory returned to supplier',
                ],
            ],
        ], $return->approved_by ?: $return->created_by);
    }

    /** Post an equal-and-opposite entry; never delete a posted journal. */
    public function reverse(?JournalEntry $entry, string $reference, string $description, ?int $userId): ?JournalEntry
    {
        if (! $entry) {
            return null;
        }

        if (JournalEntry::query()->where('reference', $reference)->exists()) {
            return JournalEntry::query()->where('reference', $reference)->first();
        }

        $lines = $entry->load('lines')->lines->map(fn ($line) => [
            'chart_account_id' => $line->chart_account_id,
            'debit' => (float) $line->credit,
            'credit' => (float) $line->debit,
            'description' => \Illuminate\Support\Str::limit('Reversal: '.$line->description, 195, ''),
        ])->all();

        return $this->journals->create([
            'entry_date' => now()->toDateString(),
            'description' => $description,
            'reference' => $reference,
            'lines' => $lines,
        ], $userId);
    }

    public function reversalReference(string $kind, int $id, int $version): string
    {
        return sprintf('%s_reversal:%d:v%d', $kind, $id, $version);
    }

    public function reference(string $kind, SaleReturn|PurchaseReturn $return): string
    {
        return sprintf('%s:%d:v%d', $kind, $return->id, $return->version);
    }

    public function account(string $code): ?ChartOfAccount
    {
        return ChartOfAccount::query()->where('code', $code)->where('status', 'active')->first();
    }

    private function cashAccount(?CashAccount $account): ?ChartOfAccount
    {
        $code = $account?->account_type === CashAccount::TYPE_BANK
            ? self::CODE_BANK
            : self::CODE_CASH;

        return ChartOfAccount::query()->where('status', 'active')
            ->where(fn ($query) => $query->where('name', $account?->account_name)->orWhere('code', $code))
            ->first() ?? $this->account($code);
    }
}
