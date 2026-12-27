<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAdjustment extends Model
{
    public const TYPE_INCREASE = 'increase';
    public const TYPE_DECREASE = 'decrease';

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'adjustment_type',
        'quantity',
        'previous_quantity',
        'new_quantity',
        'reason',
        'adjustment_date',
        'remarks',
        'user_id',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'previous_quantity' => 'decimal:3',
        'new_quantity' => 'decimal:3',
        'adjustment_date' => 'date',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
