<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCleaning extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'batch_number',
        'cleaning_date',
        'source_product_id',
        'input_quantity',
        'cleaned_product_id',
        'cleaned_quantity',
        'byproduct_product_id',
        'byproduct_quantity',
        'wastage_quantity',
        'has_milling',
        'milled_input_quantity',
        'dal_product_id',
        'dal_quantity',
        'dal_byproduct_product_id',
        'dal_byproduct_quantity',
        'milling_wastage_quantity',
        'packing_mode',
        'packed_product_id',
        'bag_weight',
        'bag_count',
        'packed_quantity',
        'loose_quantity',
        'status',
        'completed_at',
        'notes',
        'user_id',
    ];

    protected $casts = [
        'cleaning_date' => 'date',
        'input_quantity' => 'decimal:3',
        'cleaned_quantity' => 'decimal:3',
        'byproduct_quantity' => 'decimal:3',
        'wastage_quantity' => 'decimal:3',
        'has_milling' => 'boolean',
        'milled_input_quantity' => 'decimal:3',
        'dal_quantity' => 'decimal:3',
        'dal_byproduct_quantity' => 'decimal:3',
        'milling_wastage_quantity' => 'decimal:3',
        'bag_weight' => 'decimal:3',
        'bag_count' => 'integer',
        'packed_quantity' => 'decimal:3',
        'loose_quantity' => 'decimal:3',
        'completed_at' => 'datetime',
    ];

    public static function generateBatchNumber(): string
    {
        $prefix = 'CLN-'.now()->format('Ymd').'-';
        $latest = self::query()
            ->where('batch_number', 'like', $prefix.'%')
            ->latest('id')
            ->value('batch_number');

        $seq = $latest ? ((int) substr((string) $latest, -4)) + 1 : 1;

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function sourceProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'source_product_id');
    }

    public function cleanedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'cleaned_product_id');
    }

    public function byproductProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'byproduct_product_id');
    }

    public function dalProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'dal_product_id');
    }

    public function dalByproductProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'dal_byproduct_product_id');
    }

    public function packedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'packed_product_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function outputs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(StockCleaningOutput::class);
    }

    public function isPending(): bool
    {
        return ($this->status ?? self::STATUS_PENDING) === self::STATUS_PENDING;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function yieldPercentage(): float
    {
        $input = (float) $this->input_quantity;
        if ($input <= 0) {
            return 0.0;
        }

        return round(((float) $this->cleaned_quantity / $input) * 100, 1);
    }
}
