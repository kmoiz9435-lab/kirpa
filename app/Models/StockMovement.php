<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    public const TYPE_OPENING = 'opening';
    public const TYPE_PURCHASE = 'purchase';
    public const TYPE_SALE = 'sale';
    public const TYPE_PURCHASE_RETURN = 'purchase_return';
    public const TYPE_SALE_RETURN = 'sale_return';
    public const TYPE_ADJUSTMENT = 'adjustment';
    public const TYPE_CLEANING_OUT = 'cleaning_out';
    public const TYPE_CLEANING_IN = 'cleaning_in';
    public const TYPE_CLEANING_BYPRODUCT = 'cleaning_byproduct';
    public const TYPE_MILLING_OUT = 'milling_out';
    public const TYPE_MILLING_IN = 'milling_in';
    public const TYPE_MILLING_BYPRODUCT = 'milling_byproduct';

    protected $fillable = [
        'product_id',
        'lot_id',
        'type',
        'quantity',
        'balance_after',
        'reference_type',
        'reference_id',
        'note',
        'user_id',
        'occurred_at',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'balance_after' => 'decimal:3',
        'occurred_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(ProductLot::class, 'lot_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
