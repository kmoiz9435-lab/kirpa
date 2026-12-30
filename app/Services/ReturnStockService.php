<?php

namespace App\Services;

use App\Models\Product;
use App\Models\PurchaseReturn;
use App\Models\SaleReturn;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;

/**
 * Stock effects of returns through shared StockService only. Reference keys make
 * apply/reversal idempotent (never move stock twice). Both good + damaged
 * returned goods go back into on-hand. Condition preserved on line + note.
 *
 * Mixed Unit Sales/Purchasing: returned quantity uses the SAME conversion to
 * the product BASE unit; original unit preserved; no double counting.
 */
class ReturnStockService
{
    private const SALE_APPLY = 'sale_return_item';
    private const SALE_REVERSAL = 'sale_return_reversal';
    private const PURCHASE_APPLY = 'purchase_return_item';
    private const PURCHASE_REVERSAL = 'purchase_return_reversal';

    public function __construct(
        private readonly StockService $stock,
        private readonly UnitConversionService $conversion,
    ) {
    }

    /** Base-unit quantity for a return line. */
    public function baseQuantity($item): float
    {
        $stored = $item->base_quantity ?? null;
        if ($stored !== null && $stored !== '') return (float) $stored;

        $qty = (float) $item->quantity;
        if ($qty == 0.0) return 0.0;

        $product = Product::query()->find((int) $item->product_id);
        $unitId = $item->unit_id ? (int) $item->unit_id : null;
        $explicit = $item->unit_conversion ? (float) $item->unit_conversion : null;
        $unitName = $item->unit_name ?? null;

        // returned qty on a sale line inherits that line's unit; if line already base, factor 1
        if ($product) {
            return $this->conversion->toBaseQuantity($product, $qty, $unitId, $explicit, $unitName);
        }

        return round($qty, 3);
    }

    public function applySaleReturn(SaleReturn $return, ?int $userId): void
    {
        $whId = $return->warehouse_id
            ?: $return->sale?->warehouse_id
            ?: Warehouse::query()->where('is_default', true)->value('id');

        foreach ($return->items as $item) {
            if ($this->stock->hasMovement(self::SALE_APPLY, $item->id)) continue;

            $baseQty = $this->baseQuantity($item);
            $this->stock->increase(
                (int) $item->product_id, $baseQty,
                StockMovement::TYPE_SALE_RETURN, self::SALE_APPLY, (int) $item->id,
                'Sales return '.$return->return_number.' ('.$item->condition.')', $userId
            );

            if ($whId) {
                $ws = WarehouseStock::query()->firstOrCreate(
                    ['warehouse_id' => $whId, 'product_id' => $item->product_id, 'lot_id' => $item->lot_id],
                    ['quantity' => 0]
                );
                $ws->increment('quantity', $baseQty);
            }
        }
    }

    public function reverseSaleReturn(SaleReturn $return, ?int $userId): void
    {
        $whId = $return->warehouse_id
            ?: $return->sale?->warehouse_id
            ?: Warehouse::query()->where('is_default', true)->value('id');

        foreach ($return->items as $item) {
            if ($this->stock->hasMovement(self::SALE_REVERSAL, $item->id)) continue;

            $baseQty = $this->baseQuantity($item);
            $this->stock->decrease(
                (int) $item->product_id, $baseQty,
                StockMovement::TYPE_SALE_RETURN, self::SALE_REVERSAL, (int) $item->id,
                'Reversal of sales return '.$return->return_number, $userId
            );

            if ($whId) {
                $ws = WarehouseStock::query()
                    ->where('warehouse_id', $whId)
                    ->where('product_id', $item->product_id)
                    ->when($item->lot_id !== null, fn ($q) => $q->where('lot_id', $item->lot_id), fn ($q) => $q->whereNull('lot_id'))
                    ->first();
                if ($ws) {
                    $ws->decrement('quantity', $baseQty);
                }
            }
        }
    }

    public function applyPurchaseReturn(PurchaseReturn $return, ?int $userId): void
    {
        foreach ($return->items as $item) {
            if ($this->stock->hasMovement(self::PURCHASE_APPLY, $item->id)) continue;

            $this->stock->decrease(
                (int) $item->product_id, $this->baseQuantity($item),
                StockMovement::TYPE_PURCHASE_RETURN, self::PURCHASE_APPLY, (int) $item->id,
                'Purchase return '.$return->return_number.' ('.$item->condition.')', $userId
            );
        }
    }

    public function reversePurchaseReturn(PurchaseReturn $return, ?int $userId): void
    {
        foreach ($return->items as $item) {
            if ($this->stock->hasMovement(self::PURCHASE_REVERSAL, $item->id)) continue;

            $this->stock->increase(
                (int) $item->product_id, $this->baseQuantity($item),
                StockMovement::TYPE_PURCHASE_RETURN, self::PURCHASE_REVERSAL, (int) $item->id,
                'Reversal of purchase return '.$return->return_number, $userId
            );
        }
    }
}
