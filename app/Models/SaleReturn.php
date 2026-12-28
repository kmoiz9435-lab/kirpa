<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaleReturn extends Model
{
    public const STATUS_APPROVED = 'approved';
    public const STATUS_CANCELLED = 'cancelled';

    public const SETTLEMENT_INVOICE = 'invoice_adjustment';
    public const SETTLEMENT_CREDIT = 'customer_credit';
    public const SETTLEMENT_CASH = 'cash_refund';
    public const SETTLEMENT_BANK = 'bank_refund';

    public const CONDITION_GOOD = 'good';
    public const CONDITION_DAMAGED = 'damaged';

    protected $fillable = [
        'return_number',
        'sale_id',
        'party_id',
        'warehouse_id',
        'return_date',
        'reason',
        'settlement',
        'account_id',
        'return_amount',
        'inventory_cost',
        'adjustment_amount',
        'notes',
        'status',
        'effects_reversed',
        'version',
        'journal_entry_id',
        'inventory_journal_entry_id',
        'created_by',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'return_date' => 'date',
        'return_amount' => 'decimal:2',
        'inventory_cost' => 'decimal:2',
        'adjustment_amount' => 'decimal:2',
        'effects_reversed' => 'boolean',
        'approved_at' => 'datetime',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(ReturnAuditLog::class, 'return_id')->where('return_type', 'sale');
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isAdjustment(): bool
    {
        return in_array($this->settlement, [self::SETTLEMENT_INVOICE, self::SETTLEMENT_CREDIT], true);
    }

    public function isRefund(): bool
    {
        return in_array($this->settlement, [self::SETTLEMENT_CASH, self::SETTLEMENT_BANK], true);
    }

    public function settlementLabel(): string
    {
        return [
            self::SETTLEMENT_INVOICE => 'Adjust against invoice',
            self::SETTLEMENT_CREDIT => 'Customer credit balance',
            self::SETTLEMENT_CASH => 'Cash refund',
            self::SETTLEMENT_BANK => 'Bank refund',
        ][$this->settlement] ?? ucfirst(str_replace('_', ' ', (string) $this->settlement));
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($term) {
            $builder->where('return_number', 'like', '%'.$term.'%')
                ->orWhere('reason', 'like', '%'.$term.'%')
                ->orWhereHas('sale', fn (Builder $sale) => $sale->where('invoice_number', 'like', '%'.$term.'%'))
                ->orWhereHas('party', fn (Builder $party) => $party
                    ->where('party_name', 'like', '%'.$term.'%')
                    ->orWhere('party_code', 'like', '%'.$term.'%'));
        });
    }

    public function scopeBetweenDates(Builder $query, ?string $from, ?string $to): Builder
    {
        if ($from) {
            $query->whereDate('return_date', '>=', $from);
        }
        if ($to) {
            $query->whereDate('return_date', '<=', $to);
        }

        return $query;
    }

    public static function generateReturnNumber(): string
    {
        $next = (int) (static::query()->max('id') ?? 0) + 1;

        while (static::query()->where('return_number', sprintf('SRT-%05d', $next))->exists()) {
            $next++;
        }

        return sprintf('SRT-%05d', $next);
    }
}
