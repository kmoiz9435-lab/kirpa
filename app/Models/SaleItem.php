<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItem extends Model
{
    protected $fillable = [
        'sale_id',
        'product_id',
        'lot_id',
        'quantity',
        'gross_weight',
        'tare_weight',
        'claim_weight',
        'net_weight',
        'rate_type',
        'claim_rate',
        'sale_price',
        'discount',
        'total',
        'returned_quantity',
        'unit_id', 'unit_name', 'unit_conversion', 'original_quantity', 'base_quantity', 'base_unit_name',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'gross_weight' => 'decimal:3',
        'tare_weight' => 'decimal:3',
        'claim_weight' => 'decimal:3',
        'net_weight' => 'decimal:3',
        'claim_rate' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'discount' => 'decimal:2',
        'total' => 'decimal:2',
        // returned quantity is inventory precision (decimal 14,3); keep numeric string formatting consistent
        'returned_quantity' => 'decimal:3',
        'unit_conversion' => 'decimal:5',
        'original_quantity' => 'decimal:3',
        'base_quantity' => 'decimal:3',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
