<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockCleaning;
use App\Models\StockMovement;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 3-stage processing service:
 * 1) Cleaning: Raw stock -> Cleaned stock + Curancet / Byproduct + Wastage.
 * 2) Optional Milling (Dal): Cleaned stock -> Dal + Dal Byproduct + Wastage.
 * 3) Packing: Loose vs Bag packing (requires bag weight, registers Bag ProductUnit for Sales).
 *
 * Batches can be saved as `pending` (editable until completed/closed) or
 * `completed` (applies stock movements and locks the batch).
 */
class StockCleaningService
{
    public function __construct(private readonly StockService $stock)
    {
    }

    public function process(array $data, ?int $userId): StockCleaning
    {
        return $this->saveBatch($data, $userId);
    }

    public function saveBatch(array $data, ?int $userId, ?StockCleaning $existing = null, bool $allowCompletedEdit = false): StockCleaning
    {
        if ($existing && $existing->isCompleted() && ! $allowCompletedEdit) {
            throw ValidationException::withMessages([
                'status' => 'Only Super Admin can edit a completed cleaning batch.',
            ]);
        }

        $isComplete = ($data['save_mode'] ?? 'complete') !== 'pending';

        $sourceId = (int) $data['source_product_id'];
        $inputQty = round((float) $data['input_quantity'], 3);

        if ($inputQty <= 0) {
            throw ValidationException::withMessages([
                'input_quantity' => 'Input quantity to clean must be greater than zero.',
            ]);
        }

        $rawOutputs = $data['outputs'] ?? null;
        $outputRows = [];

        if (is_array($rawOutputs) && count($rawOutputs) > 0) {
            foreach ($rawOutputs as $idx => $row) {
                $pid = (int) ($row['product_id'] ?? 0);
                $qty = round((float) ($row['quantity'] ?? 0), 3);
                $type = (string) ($row['output_type'] ?? 'cleaned');
                if (! in_array($type, ['cleaned', 'byproduct', 'dal'], true)) {
                    $type = 'cleaned';
                }

                if ($pid <= 0 && $qty <= 0) {
                    continue;
                }
                if ($pid <= 0) {
                    throw ValidationException::withMessages([
                        "outputs.{$idx}.product_id" => 'Select a child output product.',
                    ]);
                }
                if ($qty <= 0) {
                    throw ValidationException::withMessages([
                        "outputs.{$idx}.quantity" => 'Output quantity must be greater than zero.',
                    ]);
                }

                $outputRows[] = [
                    'product_id' => $pid,
                    'output_type' => $type,
                    'quantity' => $qty,
                ];
            }

            if (empty($outputRows)) {
                throw ValidationException::withMessages([
                    'outputs' => 'Add at least one child output product with quantity greater than zero.',
                ]);
            }

            $totalOutputQty = round(array_sum(array_column($outputRows, 'quantity')), 3);
            if ($totalOutputQty > $inputQty + 0.0001) {
                throw ValidationException::withMessages([
                    'outputs' => 'Total child output quantity ('.number_format($totalOutputQty, 3).') cannot exceed input quantity ('.number_format($inputQty, 3).').',
                ]);
            }

            $cleanedQty = round(array_sum(array_map(
                fn ($r) => $r['output_type'] !== 'byproduct' ? $r['quantity'] : 0,
                $outputRows
            )), 3);
            $byproductQty = round(array_sum(array_map(
                fn ($r) => $r['output_type'] === 'byproduct' ? $r['quantity'] : 0,
                $outputRows
            )), 3);

            $firstCleaned = collect($outputRows)->firstWhere('output_type', '!=', 'byproduct');
            $firstByproduct = collect($outputRows)->firstWhere('output_type', 'byproduct');
            $cleanedId = $firstCleaned ? (int) $firstCleaned['product_id'] : (int) $outputRows[0]['product_id'];
            $byproductId = $firstByproduct ? (int) $firstByproduct['product_id'] : null;
            $wastageQty = max(0.0, round($inputQty - $totalOutputQty, 3));
        } else {
            $cleanedId = ! empty($data['cleaned_product_id']) ? (int) $data['cleaned_product_id'] : $sourceId;
            $byproductId = ! empty($data['byproduct_product_id']) ? (int) $data['byproduct_product_id'] : null;

            $cleanedQty = round((float) ($data['cleaned_quantity'] ?? 0), 3);
            $byproductQty = round((float) ($data['byproduct_quantity'] ?? 0), 3);

            if ($cleanedQty <= 0 && $byproductQty <= 0) {
                throw ValidationException::withMessages([
                    'cleaned_quantity' => 'Cleaned or curancet/byproduct quantity must be greater than zero.',
                ]);
            }

            if ($cleanedQty + $byproductQty > $inputQty + 0.0001) {
                throw ValidationException::withMessages([
                    'cleaned_quantity' => 'Cleaned + Curancet quantity cannot exceed the input quantity ('.number_format($inputQty, 3).').',
                ]);
            }

            if ($byproductQty > 0 && ! $byproductId) {
                throw ValidationException::withMessages([
                    'byproduct_product_id' => 'Select a Curancet / Byproduct product when curancet quantity is greater than zero.',
                ]);
            }

            if ($byproductId && ($byproductId === $sourceId || $byproductId === $cleanedId)) {
                throw ValidationException::withMessages([
                    'byproduct_product_id' => 'Curancet / Byproduct product must be separate from raw and cleaned products.',
                ]);
            }

            $wastageQty = max(0.0, round($inputQty - $cleanedQty - $byproductQty, 3));

            if ($cleanedQty > 0) {
                $outputRows[] = [
                    'product_id' => $cleanedId,
                    'output_type' => 'cleaned',
                    'quantity' => $cleanedQty,
                ];
            }
            if ($byproductId && $byproductQty > 0) {
                $outputRows[] = [
                    'product_id' => $byproductId,
                    'output_type' => 'byproduct',
                    'quantity' => $byproductQty,
                ];
            }
        }

        // Stage 2: Optional Dal / Milling
        $hasMilling = ! empty($data['has_milling']);
        $milledInputQty = $hasMilling ? round((float) ($data['milled_input_quantity'] ?? 0), 3) : 0.0;
        $dalProductId = $hasMilling && ! empty($data['dal_product_id']) ? (int) $data['dal_product_id'] : null;
        $dalQty = $hasMilling ? round((float) ($data['dal_quantity'] ?? 0), 3) : 0.0;
        $dalByproductId = $hasMilling && ! empty($data['dal_byproduct_product_id']) ? (int) $data['dal_byproduct_product_id'] : null;
        $dalByproductQty = $hasMilling ? round((float) ($data['dal_byproduct_quantity'] ?? 0), 3) : 0.0;
        $millingWastageQty = 0.0;

        if ($hasMilling) {
            if ($cleanedQty <= 0) {
                throw ValidationException::withMessages([
                    'milled_input_quantity' => 'Cleaned quantity must be greater than zero to make Dal.',
                ]);
            }
            if ($milledInputQty <= 0 || $milledInputQty > $cleanedQty + 0.0001) {
                throw ValidationException::withMessages([
                    'milled_input_quantity' => 'Quantity for Dal milling must be between 0.001 and Cleaned quantity ('.number_format($cleanedQty, 3).').',
                ]);
            }
            if (! $dalProductId) {
                throw ValidationException::withMessages([
                    'dal_product_id' => 'Select a Dal output product.',
                ]);
            }
            if ($dalQty <= 0 && $dalByproductQty <= 0) {
                throw ValidationException::withMessages([
                    'dal_quantity' => 'Dal or Dal byproduct quantity must be greater than zero.',
                ]);
            }
            if ($dalQty + $dalByproductQty > $milledInputQty + 0.0001) {
                throw ValidationException::withMessages([
                    'dal_quantity' => 'Dal + Dal byproduct cannot exceed the milled quantity ('.number_format($milledInputQty, 3).').',
                ]);
            }
            if ($dalByproductQty > 0 && ! $dalByproductId) {
                throw ValidationException::withMessages([
                    'dal_byproduct_product_id' => 'Select a Dal byproduct/chilka product when quantity is greater than zero.',
                ]);
            }
            if ($dalByproductId && in_array($dalByproductId, [$sourceId, $cleanedId, $dalProductId], true)) {
                throw ValidationException::withMessages([
                    'dal_byproduct_product_id' => 'Dal byproduct product must be separate from Raw, Cleaned, and Dal products.',
                ]);
            }

            $millingWastageQty = max(0.0, round($milledInputQty - $dalQty - $dalByproductQty, 3));
        }

        // Stage 3: Packing (Loose vs Bag vs Both)
        $rawPackingMode = (string) ($data['packing_mode'] ?? 'loose');
        $packingMode = in_array($rawPackingMode, ['loose', 'bag', 'both'], true)
            ? $rawPackingMode
            : 'loose';

        $packedProductId = $hasMilling ? $dalProductId : $cleanedId;
        $packableQty = $hasMilling ? $dalQty : $cleanedQty;
        $bagWeight = null;
        $bagCount = 0;
        $packedQty = 0.0;
        $looseQty = $packableQty;

        if ($packingMode !== 'loose') {
            $bagWeight = round((float) ($data['bag_weight'] ?? 0), 3);
            $bagCount = (int) ($data['bag_count'] ?? 0);

            if ($bagWeight <= 0) {
                throw ValidationException::withMessages([
                    'bag_weight' => 'Bag weight (KG per bag) is required when creating bag packing.',
                ]);
            }

            if ($packingMode === 'bag' && $bagCount <= 0) {
                $bagCount = (int) floor(($packableQty + 0.0001) / $bagWeight);
            }

            if ($bagCount <= 0) {
                throw ValidationException::withMessages([
                    'bag_count' => 'Number of bags must be at least 1.',
                ]);
            }

            $packedQty = round($bagCount * $bagWeight, 3);
            if ($packedQty > $packableQty + 0.0001) {
                throw ValidationException::withMessages([
                    'bag_count' => 'Packed weight ('.number_format($packedQty, 3).') exceeds available output quantity ('.number_format($packableQty, 3).').',
                ]);
            }

            $looseQty = max(0.0, round($packableQty - $packedQty, 3));
        }

        return DB::transaction(function () use (
            $existing,
            $isComplete,
            $data,
            $sourceId,
            $cleanedId,
            $byproductId,
            $inputQty,
            $cleanedQty,
            $byproductQty,
            $wastageQty,
            $hasMilling,
            $milledInputQty,
            $dalProductId,
            $dalQty,
            $dalByproductId,
            $dalByproductQty,
            $millingWastageQty,
            $packingMode,
            $packedProductId,
            $bagWeight,
            $bagCount,
            $packedQty,
            $looseQty,
            $outputRows,
            $userId
        ) {
            $attributes = [
                'cleaning_date' => $data['cleaning_date'],
                'source_product_id' => $sourceId,
                'input_quantity' => $inputQty,
                'cleaned_product_id' => $cleanedId,
                'cleaned_quantity' => $cleanedQty,
                'byproduct_product_id' => $byproductId,
                'byproduct_quantity' => $byproductQty,
                'wastage_quantity' => $wastageQty,
                'has_milling' => $hasMilling,
                'milled_input_quantity' => $milledInputQty,
                'dal_product_id' => $dalProductId,
                'dal_quantity' => $dalQty,
                'dal_byproduct_product_id' => $dalByproductId,
                'dal_byproduct_quantity' => $dalByproductQty,
                'milling_wastage_quantity' => $millingWastageQty,
                'packing_mode' => $packingMode,
                'packed_product_id' => $packedProductId,
                'bag_weight' => $bagWeight,
                'bag_count' => $bagCount,
                'packed_quantity' => $packedQty,
                'loose_quantity' => $looseQty,
                'status' => $isComplete ? StockCleaning::STATUS_COMPLETED : StockCleaning::STATUS_PENDING,
                'completed_at' => $isComplete ? now() : null,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'user_id' => $existing ? $existing->user_id : $userId,
            ];

            if ($existing) {
                if ($existing->isCompleted()) {
                    $this->reversePreviousMovements($existing, $userId);
                }
                $existing->update($attributes);
                $cleaning = $existing->fresh();
                $batchNumber = $cleaning->batch_number;
            } else {
                $batchNumber = StockCleaning::generateBatchNumber();
                $cleaning = StockCleaning::create(array_merge($attributes, [
                    'batch_number' => $batchNumber,
                ]));
            }

            $cleaning->outputs()->delete();
            if (! empty($outputRows)) {
                $cleaning->outputs()->createMany($outputRows);
            }

            // Only apply stock movements & bag unit registration when completing/closing the batch
            if ($isComplete) {
                $this->stock->decrease(
                    $sourceId,
                    $inputQty,
                    StockMovement::TYPE_CLEANING_OUT,
                    'stock_cleaning',
                    $cleaning->id,
                    'Cleaning batch '.$batchNumber.' — raw stock issued',
                    $userId
                );

                foreach ($outputRows as $row) {
                    $movementType = $row['output_type'] === 'byproduct'
                        ? StockMovement::TYPE_CLEANING_BYPRODUCT
                        : StockMovement::TYPE_CLEANING_IN;
                    $label = $row['output_type'] === 'byproduct'
                        ? 'curancet / byproduct received'
                        : ($row['output_type'] === 'dal' ? 'dal / child output received' : 'cleaned / child output received');

                    $this->stock->increase(
                        $row['product_id'],
                        $row['quantity'],
                        $movementType,
                        'stock_cleaning',
                        $cleaning->id,
                        'Cleaning batch '.$batchNumber.' — '.$label,
                        $userId
                    );
                }

                if ($hasMilling) {
                    $this->stock->decrease(
                        $cleanedId,
                        $milledInputQty,
                        StockMovement::TYPE_MILLING_OUT,
                        'stock_cleaning',
                        $cleaning->id,
                        'Batch '.$batchNumber.' — cleaned stock sent to Dal milling',
                        $userId
                    );

                    if ($dalQty > 0 && $dalProductId) {
                        $this->stock->increase(
                            $dalProductId,
                            $dalQty,
                            StockMovement::TYPE_MILLING_IN,
                            'stock_cleaning',
                            $cleaning->id,
                            'Batch '.$batchNumber.' — Dal output received',
                            $userId
                        );
                    }

                    if ($dalByproductId && $dalByproductQty > 0) {
                        $this->stock->increase(
                            $dalByproductId,
                            $dalByproductQty,
                            StockMovement::TYPE_MILLING_BYPRODUCT,
                            'stock_cleaning',
                            $cleaning->id,
                            'Batch '.$batchNumber.' — Dal byproduct / chilka received',
                            $userId
                        );
                    }
                }

                if ($packingMode !== 'loose' && $packedProductId && $bagWeight > 0) {
                    $this->ensureBagUnitOnProduct($packedProductId, $bagWeight);
                }
            }

            return $cleaning;
        });
    }

    private function reversePreviousMovements(StockCleaning $cleaning, ?int $userId): void
    {
        $movements = StockMovement::query()
            ->where('reference_type', 'stock_cleaning')
            ->where('reference_id', $cleaning->id)
            ->orderBy('id')
            ->get();

        foreach ($movements as $m) {
            $qty = (float) $m->quantity;
            if ($qty < 0) {
                $this->stock->increase(
                    $m->product_id,
                    abs($qty),
                    'cleaning_reversal',
                    'stock_cleaning_reversal',
                    $cleaning->id,
                    'Reversal for edited batch '.$cleaning->batch_number,
                    $userId
                );
            } elseif ($qty > 0) {
                $this->stock->decrease(
                    $m->product_id,
                    $qty,
                    'cleaning_reversal',
                    'stock_cleaning_reversal',
                    $cleaning->id,
                    'Reversal for edited batch '.$cleaning->batch_number,
                    $userId
                );
            }
        }

        // Clear reference_type on reversed movements so a subsequent edit only reverses the latest active set
        StockMovement::query()
            ->where('reference_type', 'stock_cleaning')
            ->where('reference_id', $cleaning->id)
            ->update(['reference_type' => 'stock_cleaning_superseded']);
    }

    private function ensureBagUnitOnProduct(int $productId, float $bagWeight): void
    {
        $product = Product::query()->find($productId);
        if (! $product) {
            return;
        }

        $bagUnit = Unit::query()
            ->where('short_name', 'Bag')
            ->orWhere('unit_name', 'Bag')
            ->first();

        if (! $bagUnit) {
            $bagUnit = Unit::create([
                'unit_name' => 'Bag',
                'short_name' => 'Bag',
                'description' => 'Packed bag unit',
                'status' => Unit::STATUS_ACTIVE,
            ]);
        }

        if ((int) $product->unit_id === (int) $bagUnit->id) {
            return;
        }

        ProductUnit::query()->updateOrCreate(
            [
                'product_id' => $product->id,
                'unit_id' => $bagUnit->id,
            ],
            [
                'unit_name' => 'Bag',
                'unit_short_name' => 'Bag',
                'conversion_factor' => $bagWeight,
                'is_base' => false,
                'status' => 'active',
            ]
        );
    }
}
