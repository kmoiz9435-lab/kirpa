<?php

namespace App\Services;

use App\Models\Broker;
use Illuminate\Validation\ValidationException;

/**
 * Server-side authority for broker commission calculations.
 */
class BrokerCommissionCalculator
{
    public function calculate(float $dealAmount, float $dealQuantity, string $type, mixed $rate): array
    {
        if (! in_array($type, [Broker::COMMISSION_PERCENT, Broker::COMMISSION_FIXED, Broker::COMMISSION_PER_UNIT], true)) {
            throw ValidationException::withMessages([
                'broker_commission_type' => 'Choose a valid commission type (percent, fixed, or per unit).',
            ]);
        }

        $rate = round(max(0, (float) $rate), 4);
        $dealAmount = round(max(0, $dealAmount), 2);
        $dealQuantity = round(max(0, $dealQuantity), 3);

        if ($type === Broker::COMMISSION_PERCENT && $rate > 100) {
            throw ValidationException::withMessages([
                'broker_commission_rate' => 'Percentage commission rate cannot exceed 100%.',
            ]);
        }

        $commissionAmount = match ($type) {
            Broker::COMMISSION_PERCENT => round($dealAmount * $rate / 100, 2),
            Broker::COMMISSION_FIXED => round($rate, 2),
            Broker::COMMISSION_PER_UNIT => round($dealQuantity * $rate, 2),
        };

        return [
            'commission_type' => $type,
            'commission_rate' => $rate,
            'commission_amount' => $commissionAmount,
            'deal_amount' => $dealAmount,
            'deal_quantity' => $dealQuantity,
        ];
    }
}
