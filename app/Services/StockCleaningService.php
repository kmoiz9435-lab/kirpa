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
 */
class StockCleaningService
{
    public function __construct(private readonly StockService $stock)
    {
    }

    public function process(array $data, ?int $userId): StockCleaning
    {
        $sourceId = (int) $data['source_product_id'];
        $cleanedId = (int) $data['cleaned_product_id'];
        $byproductId = ! empty($data['byproduct_product_id']) ? (int) $data['byproduct_product_id'] : null;

        $inputQty = round((float) $data['input_quantity'], 3);
        $cleanedQty = round((float) $data['cleaned_quantity'], 3);
        $byproductQty = round((float) ($data['byproduct_quantity'] ?? 0), 3);

        if ($inputQty <= 0) {
            throw ValidationException::withMessages([
                'input_quantity' => 'Input quantity to clean must be greater than zero.',
            ]);
        }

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

        if ($sourceId === $cleanedId) {
            throw ValidationException::withMessages([
                'cleaned_product_id' => 'Cleaned product must be different from the raw source product so stocks stay separate.',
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
            if ($dalProductId === $sourceId || $dalProductId === $cleanedId) {
                throw ValidationException::withMessages([
                    'dal_product_id' => 'Dal product must be different from Raw and Cleaned products.',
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
            $userId
        ) {
            $batchNumber = StockCleaning::generateBatchNumber();

            $cleaning = StockCleaning::create([
                'batch_number' => $batchNumber,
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
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'user_id' => $userId,
            ]);

            // Stage 1 movements
            $this->stock->decrease(
                $sourceId,
                $inputQty,
                StockMovement::TYPE_CLEANING_OUT,
                'stock_cleaning',
                $cleaning->id,
                'Cleaning batch '.$batchNumber.' — raw stock issued',
                $userId
            );

            if ($cleanedQty > 0) {
                $this->stock->increase(
                    $cleanedId,
                    $cleanedQty,
                    StockMovement::TYPE_CLEANING_IN,
                    'stock_cleaning',
                    $cleaning->id,
                    'Cleaning batch '.$batchNumber.' — cleaned stock received',
                    $userId
                );
            }

            if ($byproductId && $byproductQty > 0) {
                $this->stock->increase(
                    $byproductId,
                    $byproductQty,
                    StockMovement::TYPE_CLEANING_BYPRODUCT,
                    'stock_cleaning',
                    $cleaning->id,
                    'Cleaning batch '.$batchNumber.' — curancet / byproduct received',
                    $userId
                );
            }

            // Stage 2 movements (Optional Dal Milling)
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

            // Stage 3: Ensure Bag ProductUnit exists on the packed product so Sales offers Bag vs Loose
            if ($packingMode !== 'loose' && $packedProductId && $bagWeight > 0) {
                $this->ensureBagUnitOnProduct($packedProductId, $bagWeight);
            }

            return $cleaning;
        });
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
