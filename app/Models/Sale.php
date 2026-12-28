<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Sale extends Model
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
        'sale_order_id',
        'warehouse_id',
        'broker_id',
        'broker_commission_type',
        'broker_commission_rate',
        'broker_commission_amount',
        'sale_date',
        'truck_no',
        'gari_name',
        'credit_days',
        'due_date',
        'subtotal',
        'discount_type',
        'discount_value',
        'discount_amount',
        'freight_charges',
        'other_charges',
        'packing_amount',
        'grand_total',
        'paid_amount',
        'due_amount',
        'payment_status',
        'status',
        'is_pending_soda',
        'return_status',
        'returned_amount',
        'notes',
        'user_id',
    ];

    protected $casts = [
        'sale_date' => 'date',
        'credit_days' => 'integer',
        'due_date' => 'date',
        'subtotal' => 'decimal:2',
        'discount_value' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'freight_charges' => 'decimal:2',
        'other_charges' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'due_amount' => 'decimal:2',
        'broker_commission_rate' => 'decimal:4',
        'broker_commission_amount' => 'decimal:2',
        'is_pending_soda' => 'boolean',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function broker(): BelongsTo
    {
        return $this->belongsTo(Broker::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function saleOrder(): BelongsTo
    {
        return $this->belongsTo(SaleOrder::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function brokerCommission(): HasOne
    {
        return $this->hasOne(BrokerCommission::class, 'sale_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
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
                ->orWhere('truck_no', 'like', '%'.$term.'%')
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
            $query->whereDate('sale_date', '>=', $from);
        }

        if ($to) {
            $query->whereDate('sale_date', '<=', $to);
        }

        return $query;
    }

    public static function generateInvoiceNumber(): string
    {
        $next = (int) (static::query()->max('id') ?? 0) + 1;

        while (static::query()->where('invoice_number', sprintf('SAL-%05d', $next))->exists()) {
            $next++;
        }

        return sprintf('SAL-%05d', $next);
    }
}
