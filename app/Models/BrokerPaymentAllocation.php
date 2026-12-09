<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrokerPaymentAllocation extends Model
{
    public const TYPE_COMMISSION = 'commission';
    public const TYPE_OPENING = 'opening';

    protected $fillable = [
        'broker_payment_id',
        'broker_commission_id',
        'allocation_type',
        'amount',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(BrokerPayment::class, 'broker_payment_id');
    }

    public function commission(): BelongsTo
    {
        return $this->belongsTo(BrokerCommission::class, 'broker_commission_id');
    }
}
