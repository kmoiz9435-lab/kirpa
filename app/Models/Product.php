<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'product_name',
        'sku',
        'barcode',
        'category_id',
        'unit_id',
        'purchase_price',
        'sale_price',
        'opening_stock',
        'minimum_stock',
        'description',
        'product_image',
        'status',
    ];

    protected $casts = [
        'purchase_price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'opening_stock' => 'decimal:3',
        'minimum_stock' => 'decimal:3',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function productUnits(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }

    public function stock(): HasOne
    {
        return $this->hasOne(ProductStock::class);
    }

    public function warehouseStocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function lots(): HasMany
    {
        return $this->hasMany(ProductLot::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest();
    }

    public function getImageUrlAttribute(): ?string
    {
        if (! $this->product_image) {
            return null;
        }

        $disk = Storage::disk(config('products.image_disk', 'public'));

        return $disk->exists($this->product_image) ? $disk->url($this->product_image) : null;
    }

    public function getIsLowStockAttribute(): bool
    {
        $quantity = (float) ($this->stock?->quantity ?? 0);

        return $quantity <= (float) $this->minimum_stock;
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($term) {
            $builder->where('product_name', 'like', '%'.$term.'%')
                ->orWhere('sku', 'like', '%'.$term.'%')
                ->orWhere('barcode', 'like', '%'.$term.'%');
        });
    }

    public function scopeOfCategory(Builder $query, ?int $categoryId): Builder
    {
        return $categoryId ? $query->where('category_id', $categoryId) : $query;
    }

    public function scopeOfStatus(Builder $query, ?string $status): Builder
    {
        if (! in_array($status, [self::STATUS_ACTIVE, self::STATUS_INACTIVE], true)) {
            return $query;
        }

        return $query->where('status', $status);
    }

    /**
     * True once a real sale or purchase touches this product. Deletion is
     * blocked in that case. Future modules can rely on their line-item tables
     * as well as the stock ledger moved for those transactions.
     */
    public function hasTransactions(): bool
    {
        $ledgerTransaction = $this->stockMovements()
            ->whereNot('type', StockMovement::TYPE_OPENING)
            ->exists();

        if ($ledgerTransaction) {
            return true;
        }

        foreach (['sale_items', 'purchase_items'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('product_id', $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate the next sequential item code (ITEM-0001, ITEM-0002, ...).
     * Must be called inside a transaction for concurrency safety.
     */
    public static function generateItemCode(): string
    {
        $numbers = static::query()
            ->where('sku', 'like', 'ITEM-%')
            ->lockForUpdate()
            ->pluck('sku')
            ->map(function ($sku) {
                if (preg_match('/^ITEM-(\d+)$/', (string) $sku, $m)) {
                    return (int) $m[1];
                }
                return null;
            })
            ->filter()
            ->all();

        $next = empty($numbers) ? 1 : (max($numbers) + 1);

        do {
            $code = 'ITEM-' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $exists = static::query()->where('sku', $code)->exists();
            $next++;
        } while ($exists);

        return $code;
    }
}
