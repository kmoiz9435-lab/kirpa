<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarehouseService
{
    public function __construct(private readonly StockService $stock)
    {
    }

    public function defaultWarehouse(): Warehouse
    {
        $warehouse = Warehouse::query()
            ->where('is_default', true)
            ->first()
            ?? Warehouse::query()->active()->orderBy('id')->first();

        if (! $warehouse) {
            $warehouse = Warehouse::create([
                'name' => 'Main Warehouse',
                'code' => 'WH-001',
                'location' => 'Primary Godown',
                'is_default' => true,
                'status' => Warehouse::STATUS_ACTIVE,
            ]);
        }

        return $warehouse;
    }

    public function warehouseQuantity(int $warehouseId, int $productId, ?int $lotId = null): float
    {
        $query = WarehouseStock::query()
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId);

        if ($lotId !== null) {
            $query->where('lot_id', $lotId);
        }

        return (float) ($query->sum('quantity') ?? 0);
    }

    public function increaseWarehouseStock(int $warehouseId, int $productId, float $quantity, ?int $lotId = null): void
    {
        $ws = WarehouseStock::query()->firstOrCreate(
            ['warehouse_id' => $warehouseId, 'product_id' => $productId, 'lot_id' => $lotId],
            ['quantity' => 0]
        );
        $ws->increment('quantity', $quantity);
    }

    public function decreaseWarehouseStock(int $warehouseId, int $productId, float $quantity, ?int $lotId = null): void
    {
        $query = WarehouseStock::query()
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId);

        if ($lotId !== null) {
            $query->where('lot_id', $lotId);
        } else {
            $query->whereNull('lot_id');
        }

        $ws = $query->lockForUpdate()->first();

        if (! $ws || (float) $ws->quantity + 0.0001 < $quantity) {
            $product = Product::query()->find($productId);
            $warehouse = Warehouse::query()->find($warehouseId);
            throw ValidationException::withMessages([
                'items' => 'Insufficient stock for '.($product?->product_name ?? 'product').' in '.($warehouse?->name ?? 'source warehouse').'. Available: '.($ws ? number_format((float) $ws->quantity, 3) : '0.000').'.',
            ]);
        }

        $ws->decrement('quantity', $quantity);
    }

    /**
     * Record multiple opening stock rows in one batch for a selected warehouse.
     */
    public function recordOpeningBatch(int $warehouseId, array $items, ?string $note, ?int $userId): int
    {
        $warehouse = Warehouse::query()->findOrFail($warehouseId);

        $cleanRows = collect($items)
            ->filter(fn ($row) => ! empty($row['product_id']) && (float) ($row['quantity'] ?? 0) > 0)
            ->map(fn ($row) => [
                'product_id' => (int) $row['product_id'],
                'lot_number' => isset($row['lot_number']) && trim((string) $row['lot_number']) !== '' ? trim((string) $row['lot_number']) : null,
                'quantity' => round((float) $row['quantity'], 3),
                'purchase_price' => isset($row['purchase_price']) && $row['purchase_price'] !== '' ? round((float) $row['purchase_price'], 2) : null,
                'note' => isset($row['note']) && trim((string) $row['note']) !== '' ? trim((string) $row['note']) : null,
            ])
            ->values();

        if ($cleanRows->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one product with quantity greater than zero.',
            ]);
        }

        return DB::transaction(function () use ($warehouse, $cleanRows, $note, $userId) {
            $count = 0;
            foreach ($cleanRows as $row) {
                $product = Product::query()->findOrFail($row['product_id']);
                $qty = $row['quantity'];

                $lotId = null;
                if ($row['lot_number'] !== null) {
                    $lot = \App\Models\ProductLot::query()->firstOrCreate(
                        [
                            'product_id' => $product->id,
                            'lot_number' => $row['lot_number'],
                        ],
                        [
                            'purchase_price' => $row['purchase_price'] ?? $product->purchase_price,
                            'notes' => $row['note'] ?? ($note ?: 'Opening stock — '.$warehouse->name),
                            'status' => \App\Models\ProductLot::STATUS_ACTIVE,
                        ]
                    );
                    $lotId = $lot->id;
                }

                $this->stock->increase(
                    $product->id,
                    $qty,
                    StockMovement::TYPE_OPENING,
                    'warehouse_opening',
                    $warehouse->id,
                    $row['note'] ?? ($note ?: 'Opening stock — '.$warehouse->name),
                    $userId,
                    $lotId
                );

                $product->increment('opening_stock', $qty);
                if ($row['purchase_price'] !== null) {
                    $product->update(['purchase_price' => $row['purchase_price']]);
                }
                $this->increaseWarehouseStock($warehouse->id, $product->id, $qty, $lotId);
                $count++;
            }

            return $count;
        });
    }

    /**
     * Transfer multiple products from one warehouse to another.
     */
    public function transfer(array $data, ?int $userId): StockTransfer
    {
        $fromId = (int) $data['from_warehouse_id'];
        $toId = (int) $data['to_warehouse_id'];

        if ($fromId === $toId) {
            throw ValidationException::withMessages([
                'to_warehouse_id' => 'Destination warehouse must be different from source warehouse.',
            ]);
        }

        $items = collect($data['items'] ?? [])
            ->filter(fn ($row) => ! empty($row['product_id']) && (float) ($row['quantity'] ?? 0) > 0)
            ->map(fn ($row) => [
                'product_id' => (int) $row['product_id'],
                'lot_id' => ! empty($row['lot_id']) ? (int) $row['lot_id'] : null,
                'quantity' => round((float) $row['quantity'], 3),
            ])
            ->values();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one product with transfer quantity greater than zero.',
            ]);
        }

        $fromWarehouse = Warehouse::query()->findOrFail($fromId);
        $toWarehouse = Warehouse::query()->findOrFail($toId);

        return DB::transaction(function () use ($data, $fromWarehouse, $toWarehouse, $items, $userId) {
            $transferNumber = StockTransfer::generateTransferNumber();

            $transfer = StockTransfer::create([
                'transfer_number' => $transferNumber,
                'transfer_date' => $data['transfer_date'],
                'from_warehouse_id' => $fromWarehouse->id,
                'to_warehouse_id' => $toWarehouse->id,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'user_id' => $userId,
            ]);

            foreach ($items as $item) {
                $lotId = isset($item['lot_id']) ? (int) $item['lot_id'] : null;
                $this->decreaseWarehouseStock($fromWarehouse->id, $item['product_id'], $item['quantity'], $lotId);
                $this->increaseWarehouseStock($toWarehouse->id, $item['product_id'], $item['quantity'], $lotId);

                StockTransferItem::create([
                    'stock_transfer_id' => $transfer->id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                ]);

                // Record paired out/in movements so StockAuditCommand sum remains 0 net change
                $totalBalance = (float) (ProductStock::query()->where('product_id', $item['product_id'])->value('quantity') ?? 0);

                StockMovement::create([
                    'product_id' => $item['product_id'],
                    'type' => 'transfer_out',
                    'quantity' => -$item['quantity'],
                    'balance_after' => round($totalBalance, 3),
                    'reference_type' => 'stock_transfer',
                    'reference_id' => $transfer->id,
                    'note' => 'Transfer '.$transferNumber.': '.$fromWarehouse->name.' -> '.$toWarehouse->name,
                    'user_id' => $userId,
                    'occurred_at' => now(),
                ]);

                StockMovement::create([
                    'product_id' => $item['product_id'],
                    'type' => 'transfer_in',
                    'quantity' => $item['quantity'],
                    'balance_after' => round($totalBalance, 3),
                    'reference_type' => 'stock_transfer',
                    'reference_id' => $transfer->id,
                    'note' => 'Transfer '.$transferNumber.': '.$fromWarehouse->name.' -> '.$toWarehouse->name,
                    'user_id' => $userId,
                    'occurred_at' => now(),
                ]);
            }

            return $transfer->load(['fromWarehouse', 'toWarehouse', 'items.product']);
        });
    }
}
