<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/**
 * Server-side authority for every sale amount. Submitted totals are ignored.
 */
class SaleCalculator
{
    public function calculate(
        array $items,
        string $discountType,
        mixed $discountValue,
        mixed $paidAmount,
        mixed $freightCharges = 0,
        mixed $otherCharges = 0,
        mixed $packingAmount = 0,
    ): array {
        $normalizedItems = [];
        $subtotal = 0.0;

        foreach ($items as $item) {
            $quantity = round((float) ($item['quantity'] ?? 0), 3);
            $grossWeight = isset($item['gross_weight']) && $item['gross_weight'] !== '' ? round((float) $item['gross_weight'], 3) : null;
            $tareWeight = isset($item['tare_weight']) && $item['tare_weight'] !== '' ? round((float) $item['tare_weight'], 3) : null;
            $claimWeight = isset($item['claim_weight']) && $item['claim_weight'] !== '' ? round((float) $item['claim_weight'], 3) : null;
            $netWeight = $grossWeight !== null
                ? round(max(0, $grossWeight - (float) ($tareWeight ?? 0) - (float) ($claimWeight ?? 0)), 3)
                : (isset($item['net_weight']) && $item['net_weight'] !== '' ? round((float) $item['net_weight'], 3) : null);
            $billedWeight = $netWeight !== null ? $netWeight : $quantity;
            $rateType = ($item['rate_type'] ?? 'kg') === '40kg' ? '40kg' : 'kg';
            $claimRate = round((float) ($item['claim_rate'] ?? 0), 2);
            $price = round((float) ($item['sale_price'] ?? 0), 2);
            $netRate = max(0, $price - $claimRate);
            $discount = round((float) ($item['discount'] ?? 0), 2);
            $effectiveQty = $rateType === '40kg' ? ($billedWeight / 40) : $billedWeight;
            $gross = round($effectiveQty * $netRate, 2);

            if ($discount > $gross) {
                throw ValidationException::withMessages([
                    'items' => 'An item discount cannot exceed the line total.',
                ]);
            }

            $lineTotal = round(max(0, $gross - $discount), 2);
            $subtotal = round($subtotal + $lineTotal, 2);

            $normalizedItems[] = [
                'product_id' => (int) $item['product_id'],
                'quantity' => $quantity,
                'gross_weight' => $grossWeight,
                'tare_weight' => $tareWeight,
                'claim_weight' => $claimWeight,
                'net_weight' => $netWeight,
                'rate_type' => $rateType,
                'claim_rate' => $claimRate,
                'sale_price' => $price,
                'discount' => $discount,
                'total' => $lineTotal,
                // Mixed unit sales: preserve original unit; stock conversion handled by UnitConversionService
                'unit_id' => isset($item['unit_id']) && $item['unit_id'] !== '' ? (int) $item['unit_id'] : null,
                'unit_name' => $item['unit_name'] ?? null,
                'unit_conversion' => isset($item['unit_conversion']) && (float) $item['unit_conversion'] > 0 ? round((float) $item['unit_conversion'], 5) : 1.0,
                'original_quantity' => $quantity,
            ];
        }

        if ($normalizedItems === []) {
            throw ValidationException::withMessages(['items' => 'Add at least one product.']);
        }

        if (! in_array($discountType, ['fixed', 'percent'], true)) {
            throw ValidationException::withMessages([
                'discount_type' => 'Choose a fixed or percentage discount.',
            ]);
        }

        $discountValue = round(max(0, (float) $discountValue), 2);

        if ($discountType === 'percent' && $discountValue > 100) {
            throw ValidationException::withMessages([
                'discount_value' => 'A percentage discount cannot exceed 100%.',
            ]);
        }

        $discountAmount = $discountType === 'percent'
            ? round($subtotal * $discountValue / 100, 2)
            : min($discountValue, $subtotal);
        $discountAmount = round(min($discountAmount, $subtotal), 2);
        $freight = round(max(0, (float) ($freightCharges ?? 0)), 2);
        $other = round(max(0, (float) ($otherCharges ?? 0)), 2);
        $packing = round(max(0, (float) ($packingAmount ?? 0)), 2);
        $chargesTotal = round($freight + $other + $packing, 2);

        $grandTotal = round(max(0, $subtotal - $discountAmount + $chargesTotal), 2);
        $paidAmount = round(max(0, (float) $paidAmount), 2);

        if ($paidAmount > $grandTotal) {
            throw ValidationException::withMessages([
                'paid_amount' => 'Paid amount cannot be greater than the grand total.',
            ]);
        }

        $dueAmount = round($grandTotal - $paidAmount, 2);
        $paymentStatus = $dueAmount <= 0
            ? 'paid'
            : ($paidAmount > 0 ? 'partial' : 'unpaid');

        return [
            'items' => $normalizedItems,
            'subtotal' => $subtotal,
            'discount_type' => $discountType,
            'discount_value' => $discountValue,
            'discount_amount' => $discountAmount,
            'freight_charges' => $freight,
            'other_charges' => $other,
            'packing_amount' => $packing,
            'charges_total' => $chargesTotal,
            'grand_total' => $grandTotal,
            'paid_amount' => $paidAmount,
            'due_amount' => $dueAmount,
            'payment_status' => $paymentStatus,
        ];
    }
}
