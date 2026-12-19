<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Sales decrease stock through one real movement per line. Editing reverses
 * the old sale before applying new lines; cancellation reverses exactly once.
 * Reference keys make repeat operations no-ops.
 *
 * Mixed Unit Sales: stock is always deducted in the product's BASE unit. The
 * per-line original quantity + unit are preserved; base quantity is derived via
 * UnitConversionService and stored. Existing (no-unit) lines = base, factor 1.
 */
class SaleStockService
{
    private const REF_SALE = 'sale_item';
    private const REF_REVERSAL = 'sale_reversal';

    public function __construct(
        private readonly StockService $stock,
        private readonly UnitConversionService $conversion,
    ) {
    }

    /** Base-unit quantity for a line. */
    public function baseQuantity($item): float
    {
        if (is_array($item)) {
            $stored = $item['base_quantity'] ?? null;
            if ($stored !== null && $stored !== '') return (float) $stored;
            $qty = (float) ($item['quantity'] ?? 0);
            $productId = (int) ($item['product_id'] ?? 0);
            $unitId = isset($item['unit_id']) && $item['unit_id'] !== '' ? (int) $item['unit_id'] : null;
            $explicit = isset($item['unit_conversion']) && (float) $item['unit_conversion'] > 0 ? (float) $item['unit_conversion'] : null;
            $unitName = $item['unit_name'] ?? null;
        } else {
            $stored = $item->base_quantity ?? null;
            if ($stored !== null && $stored !== '') return (float) $stored;
            $qty = (float) $item->quantity;
            $productId = (int) $item->product_id;
            $unitId = $item->unit_id ? (int) $item->unit_id : null;
            $explicit = $item->unit_conversion ? (float) $item->unit_conversion : null;
            $unitName = $item->unit_name ?? null;
        }

        if ($qty == 0.0) return 0.0;

        $product = Product::query()->find($productId);

        return $product
            ? $this->conversion->toBaseQuantity($product, $qty, $unitId, $explicit, $unitName)
            : round($qty, 3);
    }

    public function assertStockAvailable(Collection $items): void
    {
        foreach ($this->quantities($items) as $productId => $quantity) {
            $available = $this->stock->quantity((int) $productId);

            if ($available + 0.0001 < $quantity) {
                $product = Product::query()->find($productId);

                throw ValidationException::withMessages([
                    'items' => 'Insufficient stock for '.($product?->product_name ?? 'a product').'. Available: '.number_format($available, 3).', requested: '.number_format($quantity, 3).' (base unit).',
                ]);
            }
        }
    }

    public function assertEditWillNotGoNegative(Sale $sale, Collection $newItems): void
    {
        $oldQuantities = $this->quantities($sale->items);
        $newQuantities = $this->quantities($newItems);

        foreach ($oldQuantities->keys()->merge($newQuantities->keys())->unique() as $productId) {
            $available = $this->stock->quantity((int) $productId)
                + (float) $oldQuantities->get($productId, 0)
                - (float) $newQuantities->get($productId, 0);

            if ($available < -0.0001) {
                $product = Product::query()->find($productId);

                throw ValidationException::withMessages([
                    'items' => 'This edit would make stock negative for '.($product?->product_name ?? 'a product').'.',
                ]);
            }
        }
    }

    public function apply(Sale $sale, ?int $userId): void
    {
        foreach ($sale->items as $item) {
            if ($this->stock->hasMovement(self::REF_SALE, $item->id)) {
                continue;
            }

            $base = $this->baseQuantity($item);
            $product = Product::query()->find($item->product_id);
            $unitName = $item->unit_name ?: ($product?->unit?->unit_name ?? 'Unit');
            $baseUnit = $product?->unit?->unit_name ?? 'Unit';

            // persist conversion + original unit on the line (no double counting)
            $item->forceFill([
                'original_quantity' => (float) $item->quantity,
                'unit_name' => $unitName,
                'base_quantity' => $base,
                'base_unit_name' => $baseUnit,
            ])->save();

            $this->stock->decrease(
                $item->product_id,
                $base,
                StockMovement::TYPE_SALE,
                self::REF_SALE,
                $item->id,
                'Sale '.$sale->invoice_number,
                $userId
            );

            $whId = $sale->warehouse_id ?: Warehouse::query()->where('is_default', true)->value('id');
            if ($whId) {
                $ws = WarehouseStock::query()->where('warehouse_id', $whId)->where('product_id', $item->product_id)->first();
                if ($ws) {
                    $newQty = max(0, round((float) $ws->quantity - $base, 3));
                    $ws->update(['quantity' => $newQty]);
                }
            }
        }
    }

    public function reverse(Sale $sale, ?int $userId): void
    {
        foreach ($sale->items as $item) {
            if ($this->stock->hasMovement(self::REF_REVERSAL, $item->id)) {
                continue;
            }

            $this->stock->increase(
                $item->product_id,
                $this->baseQuantity($item), // same base conversion; never double
                StockMovement::TYPE_SALE,
                self::REF_REVERSAL,
                $item->id,
                'Reversal of sale '.$sale->invoice_number,
                $userId
            );
        }
    }

    private function quantities(Collection $items): Collection
    {
        return $items->groupBy(fn ($row) => is_array($row) ? $row['product_id'] : $row->product_id)
            ->map(fn (Collection $rows) => round($rows->sum(fn ($row) => $this->baseQuantity($row)), 3));
    }
}
