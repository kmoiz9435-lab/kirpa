<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use Illuminate\Validation\ValidationException;

/**
 * Thin helper over the stock tables introduced in Step 3, shared by the sales
 * module. It never writes directly to a product record; current quantity and
 * immutable movement history are always updated together.
 */
class StockService
{
    public function quantity(int $productId): float
    {
        return (float) (ProductStock::query()->where('product_id', $productId)->value('quantity') ?? 0);
    }

    public function hasMovement(string $referenceType, int $referenceId): bool
    {
        return StockMovement::query()
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->exists();
    }

    public function increase(
        int $productId,
        float $quantity,
        string $movementType,
        string $referenceType,
        int $referenceId,
        string $note,
        ?int $userId,
        ?int $lotId = null
    ): void {
        $stock = ProductStock::query()->firstOrCreate(
            ['product_id' => $productId],
            ['quantity' => 0]
        );
        $stock->increment('quantity', $quantity);

        StockMovement::create([
            'product_id' => $productId,
            'lot_id' => $lotId,
            'type' => $movementType,
            'quantity' => $quantity,
            'balance_after' => round($this->quantity($productId), 3),
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'note' => $note,
            'user_id' => $userId,
            'occurred_at' => now(),
        ]);
    }

    public function decrease(
        int $productId,
        float $quantity,
        string $movementType,
        string $referenceType,
        int $referenceId,
        string $note,
        ?int $userId,
        ?int $lotId = null
    ): void {
        $stock = ProductStock::query()->where('product_id', $productId)->lockForUpdate()->first();

        if (! $stock) {
            $stock = ProductStock::create([
                'product_id' => $productId,
                'quantity' => 0,
            ]);
        }

        $stock->decrement('quantity', $quantity);

        StockMovement::create([
            'product_id' => $productId,
            'lot_id' => $lotId,
            'type' => $movementType,
            'quantity' => -$quantity,
            'balance_after' => round($this->quantity($productId), 3),
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'note' => $note,
            'user_id' => $userId,
            'occurred_at' => now(),
        ]);
    }
}
