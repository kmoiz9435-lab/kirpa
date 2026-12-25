<?php

namespace App\Services;

use App\Models\StockAdjustment;
use App\Models\StockMovement;
use Illuminate\Validation\ValidationException;

/**
 * Applies a controlled adjustment through the shared stock service, so the
 * current quantity and the movement ledger are always written together.
 */
class StockAdjustmentService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly WarehouseService $warehouses,
    ) {
    }

    public function apply(StockAdjustment $adjustment, ?int $userId): StockAdjustment
    {
        $quantity = (float) $adjustment->quantity;

        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'Adjustment quantity must be greater than zero.',
            ]);
        }

        $previous = $this->stock->quantity($adjustment->product_id);
        $increase = $adjustment->adjustment_type === StockAdjustment::TYPE_INCREASE;

        if (! $increase && $previous + 0.0001 < $quantity) {
            throw ValidationException::withMessages([
                'quantity' => 'Adjustment cannot make stock negative. Available: '.number_format($previous, 3).'.',
            ]);
        }

        $method = $increase ? 'increase' : 'decrease';
        if ($adjustment->warehouse_id) {
            if ($increase) {
                $this->warehouses->increaseWarehouseStock($adjustment->warehouse_id, $adjustment->product_id, $quantity);
            } else {
                $this->warehouses->decreaseWarehouseStock($adjustment->warehouse_id, $adjustment->product_id, $quantity);
            }
        }
        $this->stock->{$method}(
            $adjustment->product_id,
            $quantity,
            StockMovement::TYPE_ADJUSTMENT,
            'stock_adjustment',
            $adjustment->id,
            'Stock adjustment: '.$adjustment->reason,
            $userId
        );

        $adjustment->update([
            'previous_quantity' => round($previous, 3),
            'new_quantity' => round($increase ? $previous + $quantity : $previous - $quantity, 3),
        ]);

        return $adjustment->fresh();
    }
}
