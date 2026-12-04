<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductUnit extends Model
{
    protected $fillable = ['product_id', 'unit_id', 'unit_name', 'unit_short_name', 'conversion_factor', 'is_base', 'status'];

    protected $casts = ['conversion_factor' => 'decimal:5', 'is_base' => 'boolean'];

    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function unit(): BelongsTo { return $this->belongsTo(Unit::class); }
}
