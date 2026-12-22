<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCleaningOutput extends Model
{
    protected $fillable = [
        'stock_cleaning_id',
        'product_id',
        'output_type',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
    ];

    public function cleaning(): BelongsTo
    {
        return $this->belongsTo(StockCleaning::class, 'stock_cleaning_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
