<?php

namespace App\Console\Commands;

use App\Services\StockLedgerService;
use Illuminate\Console\Command;

class StockAuditCommand extends Command
{
    protected $signature = 'stock:audit {--product= : Limit the audit to one product ID}';

    protected $description = 'Reconcile current stock against opening stock plus all movement history';

    public function handle(StockLedgerService $ledger): int
    {
        $productId = $this->option('product') ? (int) $this->option('product') : null;

        $rows = $ledger->reconciliation($productId);

        if ($rows->isEmpty()) {
            $this->warn('No products found to audit.');

            return self::SUCCESS;
        }

        $this->table(
            ['Product', 'SKU', 'Expected', 'Actual', 'Difference', 'Status'],
            $rows->map(fn (array $row) => [
                $row['product_name'],
                $row['sku'],
                number_format($row['expected'], 3),
                number_format($row['actual'], 3),
                number_format($row['difference'], 3),
                $row['consistent'] ? 'OK' : 'MISMATCH',
            ])->all()
        );

        $mismatches = $rows->filter(fn (array $row) => ! $row['consistent']);

        if ($mismatches->isNotEmpty()) {
            $this->error($mismatches->count().' product(s) do not reconcile.');

            return self::FAILURE;
        }

        $this->info($rows->count().' product(s) reconciled: opening stock + movements = current stock.');

        return self::SUCCESS;
    }
}
