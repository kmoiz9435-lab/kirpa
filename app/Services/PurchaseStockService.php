<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Purchase stock effects through shared StockService. One increase + at most
 * one reversal per line, reference-keyed no-ops.
 *
 * Mixed Unit Sales/Purchasing: stock added in BASE unit; original qty + unit
 * preserved; base derived via UnitConversionService; no double counting;
 * purchase returns use the SAME conversion (reverseItems).
 */
class PurchaseStockService
{
    private const REF_PURCHASE = 'purchase_item';
    private const REF_REVERSAL = 'purchase_reversal';

    public function __construct(
        private readonly StockService $stock,
        private readonly UnitConversionService $conversion,
    ) {
    }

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

    public function apply(Purchase $purchase, ?int $userId): void
    {
        foreach ($purchase->items as $item) {
            if ($this->stock->hasMovement(self::REF_PURCHASE, $item->id)) {
                continue;
            }

            $base = $this->baseQuantity($item);
            $product = Product::query()->find($item->product_id);
            $unitName = $item->unit_name ?: ($product?->unit?->unit_name ?? 'Unit');
            $baseUnit = $product?->unit?->unit_name ?? 'Unit';

            $item->forceFill([
                'original_quantity' => (float) $item->quantity,
                'unit_name' => $unitName,
                'base_quantity' => $base,
                'base_unit_name' => $baseUnit,
            ])->save();

            $this->stock->increase(
                $item->product_id,
                $base,
                StockMovement::TYPE_PURCHASE,
                self::REF_PURCHASE,
                $item->id,
                'Purchase '.$purchase->invoice_number,
                $userId,
                $item->lot_id
            );

            $whId = $purchase->warehouse_id ?: Warehouse::query()->where('is_default', true)->value('id');
            if ($whId) {
                $ws = WarehouseStock::query()->firstOrCreate(
                    ['warehouse_id' => $whId, 'product_id' => $item->product_id, 'lot_id' => $item->lot_id],
                    ['quantity' => 0]
                );
                $ws->increment('quantity', $base);
            }
        }
    }

    public function reverse(Purchase $purchase, ?int $userId): void
    {
        $this->reverseItems($purchase->items, $purchase->invoice_number, $userId, $purchase->warehouse_id);
    }

    public function reverseItems(Collection $items, string $invoiceNumber, ?int $userId, ?int $warehouseId = null): void
    {
        foreach ($items as $item) {
            if ($this->stock->hasMovement(self::REF_REVERSAL, $item->id)) {
                continue;
            }

            $base = $this->baseQuantity($item);
            $this->stock->decrease(
                $item->product_id,
                $base, // same base conversion; purchase returns too; no double
                StockMovement::TYPE_PURCHASE,
                self::REF_REVERSAL,
                $item->id,
                'Reversal of purchase '.$invoiceNumber,
                $userId,
                $item->lot_id
            );

            $whId = $warehouseId ?: Warehouse::query()->where('is_default', true)->value('id');
            if ($whId) {
                $ws = WarehouseStock::query()
                    ->where('warehouse_id', $whId)
                    ->where('product_id', $item->product_id)
                    ->when($item->lot_id !== null, fn ($q) => $q->where('lot_id', $item->lot_id), fn ($q) => $q->whereNull('lot_id'))
                    ->first();
                if ($ws) {
                    $ws->update(['quantity' => max(0, round((float) $ws->quantity - $base, 3))]);
                }
            }
        }
    }

    public function assertEditWillNotGoNegative(Purchase $purchase, Collection $newItems): void
    {
        $oldQuantities = $this->quantities($purchase->items);
        $newQuantities = $this->quantities($newItems);

        foreach ($oldQuantities->keys()->merge($newQuantities->keys())->unique() as $productId) {
            $current = $this->stock->quantity((int) $productId);
            $final = $current - (float) ($oldQuantities->get($productId, 0)) + (float) ($newQuantities->get($productId, 0));

            if ($final < -0.0001) {
                $product = $purchase->items->firstWhere('product_id', $productId)?->product;

                throw ValidationException::withMessages([
                    'items' => 'This edit would make stock negative for '.($product?->product_name ?? 'a product').'.',
                ]);
            }
        }
    }

    private function quantities(Collection $items): Collection
    {
        return $items->groupBy(fn ($row) => is_array($row) ? $row['product_id'] : $row->product_id)
            ->map(fn (Collection $rows) => round($rows->sum(fn ($row) => $this->baseQuantity($row)), 3));
    }
}
