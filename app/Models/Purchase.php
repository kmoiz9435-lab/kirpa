<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends Model
{
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_CANCELLED = 'cancelled';

    public const PAYMENT_PAID = 'paid';
    public const PAYMENT_PARTIAL = 'partial';
    public const PAYMENT_UNPAID = 'unpaid';

    public const DISCOUNT_FIXED = 'fixed';
    public const DISCOUNT_PERCENT = 'percent';

    protected $fillable = [
        'invoice_number',
        'party_id',
        'purchase_date',
        'subtotal',
        'discount_type',
        'discount_value',
        'discount_amount',
        'grand_total',
        'paid_amount',
        'due_amount',
        'payment_status',
        'notes',
        'status',
        'return_status',
        'returned_amount',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'subtotal' => 'decimal:2',
        'discount_value' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'due_amount' => 'decimal:2',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PurchasePayment::class);
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($term) {
            $builder->where('invoice_number', 'like', '%'.$term.'%')
                ->orWhereHas('party', fn (Builder $party) => $party
                    ->where('party_name', 'like', '%'.$term.'%')
                    ->orWhere('party_code', 'like', '%'.$term.'%'));
        });
    }

    public function scopeOfPaymentStatus(Builder $query, ?string $status): Builder
    {
        if (! in_array($status, [self::PAYMENT_PAID, self::PAYMENT_PARTIAL, self::PAYMENT_UNPAID], true)) {
            return $query;
        }

        return $query->where('payment_status', $status);
    }

    public function scopeOfStatus(Builder $query, ?string $status): Builder
    {
        if (! in_array($status, [self::STATUS_CONFIRMED, self::STATUS_CANCELLED], true)) {
            return $query;
        }

        return $query->where('status', $status);
    }

    public function scopeBetweenDates(Builder $query, ?string $from, ?string $to): Builder
    {
        if ($from) {
            $query->whereDate('purchase_date', '>=', $from);
        }

        if ($to) {
            $query->whereDate('purchase_date', '<=', $to);
        }

        return $query;
    }

    public static function generateInvoiceNumber(): string
    {
        $next = (int) (static::query()->max('id') ?? 0) + 1;

        while (static::query()->where('invoice_number', sprintf('PUR-%05d', $next))->exists()) {
            $next++;
        }

        return sprintf('PUR-%05d', $next);
    }
}
