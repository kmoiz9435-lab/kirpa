<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Unit;

/**
 * Mixed Unit conversion. One accurate stock balance in the product's BASE unit
 * (products.unit_id). Extra `product_units` rows define sellable/buyable units
 * with a conversion factor TO base. original qty is preserved; base qty derived.
 * Existing records (no unit info) are treated as base unit, factor 1. No double.
 */
class UnitConversionService
{
    /** Available units for a product (base + active extras). */
    public function availableUnits(Product $product): array
    {
        $baseName = $product->unit?->unit_name ?? 'Unit';
        $baseShort = $product->unit?->short_name ?? $baseName;

        $units = [[
            'unit_id' => $product->unit_id,
            'unit_name' => $baseName,
            'unit_short_name' => $baseShort,
            'conversion_factor' => 1.0,
            'is_base' => true,
        ]];

        $extras = ProductUnit::query()->where('product_id', $product->id)->where('status', 'active')->with('unit')->get();
        foreach ($extras as $extra) {
            if ($extra->is_base || (int) $extra->unit_id === (int) $product->unit_id) continue;
            $units[] = [
                'unit_id' => $extra->unit_id,
                'unit_name' => $extra->unit_name ?: ($extra->unit?->unit_name ?? 'Unit'),
                'unit_short_name' => $extra->unit_short_name ?: ($extra->unit?->short_name ?? null),
                'conversion_factor' => (float) $extra->conversion_factor,
                'is_base' => false,
            ];
        }

        return $units;
    }

    /** Conversion factor to base for a chosen unit; explicit override wins; base/unknown = 1. */
    public function factorToBase(Product $product, ?int $unitId, ?float $explicitFactor = null, ?string $unitName = null): float
    {
        // base unit
        if ($unitId === null || (int) $unitId === (int) $product->unit_id || $unitId === 0) {
            return 1.0;
        }

        // authoritative `product_units` mapping wins over any client-supplied value
        $extra = ProductUnit::query()
            ->where('product_id', $product->id)
            ->where('unit_id', $unitId)
            ->where('status', 'active')
            ->first();

        if ($extra) return round((float) $extra->conversion_factor, 5);

        // match by name fallback
        if ($unitName) {
            $named = ProductUnit::query()->where('product_id', $product->id)->where('status', 'active')
                ->where(fn ($q) => $q->where('unit_name', $unitName))->first();
            if ($named) return round((float) $named->conversion_factor, 5);
        }

        // global unit fallback: use explicit factor (> 1) or detect weight/pack size from unit name
        $unit = Unit::query()->find($unitId);
        if ($unit) {
            if ($explicitFactor !== null && $explicitFactor > 0 && $explicitFactor != 1.0) {
                return round($explicitFactor, 5);
            }
            $text = trim(($unit->unit_name ?? '') . ' ' . ($unit->short_name ?? ''));
            $baseShort = strtoupper(trim((string) ($product->unit?->short_name ?? '')));
            $baseName = strtoupper(trim((string) ($product->unit?->unit_name ?? '')));
            $uShort = strtoupper(trim((string) $unit->short_name));
            $uName = strtoupper(trim((string) $unit->unit_name));
            $isBaseTon = in_array($baseShort, ['TON', 'MT'], true) || $baseName === 'TON';

            if ($isBaseTon) {
                if (preg_match('/(\d+(?:\.\d+)?)\s*(?:kg|kilo)/i', $text, $m)) {
                    return round((float) $m[1] / 1000.0, 5);
                }
                if ($uShort === 'KG' || $uName === 'KILOGRAM') {
                    return 0.001;
                }
                if ($uShort === 'GM' || str_contains($uName, 'GRAM')) {
                    return 0.000001;
                }
            }

            if ($baseShort === 'KG' || $baseName === 'KILOGRAM') {
                if (preg_match('/(\d+(?:\.\d+)?)\s*(?:kg|kilo)/i', $text, $m)) {
                    return round((float) $m[1], 5);
                }
                if ($uShort === 'TON' || $uShort === 'MT' || $uName === 'TON') {
                    return 1000.0;
                }
            }

            if (preg_match('/(\d+(?:\.\d+)?)/', $text, $m)) {
                return round((float) $m[1], 5);
            }
        }

        return 1.0; // unknown unit -> base, never silently lose stock
    }

    /** Convert a quantity in the chosen unit to base-unit quantity. */
    public function toBaseQuantity(Product $product, float $quantity, ?int $unitId = null, ?float $explicitFactor = null, ?string $unitName = null): float
    {
        $factor = $this->factorToBase($product, $unitId, $explicitFactor, $unitName);
        return round($quantity * $factor, 3);
    }

    /** Convert a base-unit quantity back to a chosen unit (e.g. reports). */
    public function fromBaseQuantity(Product $product, float $baseQuantity, ?int $unitId = null, ?float $explicitFactor = null): float
    {
        $factor = $this->factorToBase($product, $unitId, $explicitFactor);
        if ($factor == 0.0) return round($baseQuantity, 3);
        return round($baseQuantity / $factor, 3);
    }

    /** Unit display name for a unit id on a product. */
    public function unitName(Product $product, ?int $unitId, ?string $fallback = null): string
    {
        foreach ($this->availableUnits($product) as $u) {
            if ((int) ($u['unit_id'] ?? -1) === (int) $unitId) return (string) $u['unit_name'];
        }
        return $fallback ?: ($product->unit?->unit_name ?? 'Unit');
    }

    public function baseUnitName(Product $product): string
    {
        return $product->unit?->unit_name ?? 'Unit';
    }
}
