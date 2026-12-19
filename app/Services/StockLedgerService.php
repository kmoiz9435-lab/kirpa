<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only helpers over the Step 3 stock tables. Nothing here writes stock:
 * current quantity lives in product_stocks and the audit trail in
 * stock_movements, and this service only reports/reconciles them.
 */
class StockLedgerService
{
    public const STATUS_IN = 'in';
    public const STATUS_LOW = 'low';
    public const STATUS_OUT = 'out';

    public function quantity(Product $product): float
    {
        return (float) ($product->stock?->quantity ?? 0);
    }

    public function status(Product $product): string
    {
        $quantity = $this->quantity($product);

        if ($quantity <= 0) {
            return self::STATUS_OUT;
        }

        return $quantity <= (float) $product->minimum_stock ? self::STATUS_LOW : self::STATUS_IN;
    }

    public function labels(): array
    {
        return [
            'opening' => 'Opening Stock',
            'purchase' => 'Purchase',
            'sale' => 'Sale',
            'purchase_reversal' => 'Purchase Cancellation',
            'sale_reversal' => 'Sales Cancellation',
            'adjustment_increase' => 'Stock Adjustment (Increase)',
            'adjustment_decrease' => 'Stock Adjustment (Decrease)',
            'cleaning_out' => 'Cleaning (Raw Used)',
            'cleaning_in' => 'Cleaning (Cleaned Output)',
            'cleaning_byproduct' => 'Cleaning (Curancet / Byproduct)',
            'milling_out' => 'Dal Milling (Cleaned Used)',
            'milling_in' => 'Dal Milling (Dal Output)',
            'milling_byproduct' => 'Dal Milling (Byproduct / Chilka)',
            'cleaning_reversal' => 'Cleaning Edit Reversal',
            'transfer_out' => 'Warehouse Transfer (Out)',
            'transfer_in' => 'Warehouse Transfer (In)',
            'purchase_return' => 'Purchase Return',
            'sale_return' => 'Sales Return',
            'purchase_return_reversal' => 'Purchase Return Cancellation',
            'sale_return_reversal' => 'Sales Return Cancellation',
        ];
    }

    public function label(StockMovement $movement): string
    {
        $key = $movement->type;

        if ($movement->reference_type === 'purchase_reversal') {
            $key = 'purchase_reversal';
        } elseif ($movement->reference_type === 'sale_reversal') {
            $key = 'sale_reversal';
        } elseif ($movement->reference_type === 'purchase_return_reversal') {
            $key = 'purchase_return_reversal';
        } elseif ($movement->reference_type === 'sale_return_reversal') {
            $key = 'sale_return_reversal';
        } elseif ($movement->type === StockMovement::TYPE_ADJUSTMENT) {
            $key = $movement->quantity >= 0 ? 'adjustment_increase' : 'adjustment_decrease';
        }

        return $this->labels()[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }

    public function isIn(StockMovement $movement): bool
    {
        return (float) $movement->quantity > 0;
    }

    public function todayTotals(): array
    {
        $rows = DB::table('stock_movements')
            ->whereDate('occurred_at', now()->toDateString())
            ->selectRaw('COALESCE(SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END), 0) AS stock_in,
                         COALESCE(SUM(CASE WHEN quantity < 0 THEN -quantity ELSE 0 END), 0) AS stock_out')
            ->first();

        return [
            'in' => (float) ($rows->stock_in ?? 0),
            'out' => (float) ($rows->stock_out ?? 0),
        ];
    }

    public function counts(): array
    {
        $rows = Product::query()
            ->with('stock')
            ->get(['id', 'minimum_stock']);

        $low = 0;
        $out = 0;

        foreach ($rows as $product) {
            $status = $this->status($product);
            if ($status === self::STATUS_LOW) {
                $low++;
            } elseif ($status === self::STATUS_OUT) {
                $out++;
            }
        }

        return [
            'products' => $rows->count(),
            'units' => (float) $rows->sum(fn (Product $product) => $this->quantity($product)),
            'low' => $low,
            'out' => $out,
        ];
    }

    /**
     * Current stock must equal opening stock plus every movement after the
     * opening entry. The opening movement is the ledger representation of the
     * opening_stock field itself, so including both would double count.
     * Returns one row per product with the expected, actual and difference.
     */
    public function reconciliation(?int $productId = null): Collection
    {
        $products = Product::query()
            ->when($productId, fn ($query) => $query->where('id', $productId))
            ->with('stock')
            ->orderBy('product_name')
            ->get(['id', 'product_name', 'sku', 'opening_stock']);

        $movementTotals = DB::table('stock_movements')
            ->when($productId, fn ($query) => $query->where('product_id', $productId))
            ->where('type', '!=', 'opening')
            ->groupBy('product_id')
            ->selectRaw('product_id, COALESCE(SUM(quantity), 0) AS movement_total')
            ->pluck('movement_total', 'product_id');

        return $products->map(function (Product $product) use ($movementTotals) {
            $expected = round((float) $product->opening_stock + (float) ($movementTotals->get($product->id) ?? 0), 3);
            $actual = round($this->quantity($product), 3);

            return [
                'product_id' => $product->id,
                'product_name' => $product->product_name,
                'sku' => $product->sku,
                'expected' => $expected,
                'actual' => $actual,
                'difference' => round($actual - $expected, 3),
                'consistent' => abs($actual - $expected) < 0.001,
            ];
        });
    }
}
