<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Broker extends Model
{
    public const APPLICABLE_SALES = 'sales';
    public const APPLICABLE_PURCHASES = 'purchases';
    public const APPLICABLE_BOTH = 'both';

    public const COMMISSION_PERCENT = 'percent';
    public const COMMISSION_FIXED = 'fixed';
    public const COMMISSION_PER_UNIT = 'per_unit';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'broker_code',
        'broker_name',
        'mobile',
        'whatsapp',
        'email',
        'city',
        'address',
        'tax_id',
        'applicable_on',
        'commission_type',
        'default_commission_rate',
        'opening_payable',
        'notes',
        'status',
    ];

    protected $casts = [
        'default_commission_rate' => 'decimal:4',
        'opening_payable' => 'decimal:2',
    ];

    public function commissions(): HasMany
    {
        return $this->hasMany(BrokerCommission::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BrokerPayment::class);
    }

    public function ledgerAdjustments(): HasMany
    {
        return $this->hasMany(BrokerLedgerAdjustment::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public static function generateCode(): string
    {
        $next = (int) (static::query()->max('id') ?? 0) + 1;

        while (static::query()->where('broker_code', sprintf('BRK-%05d', $next))->exists()) {
            $next++;
        }

        return sprintf('BRK-%05d', $next);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($term) {
            $builder->where('broker_name', 'like', '%'.$term.'%')
                ->orWhere('broker_code', 'like', '%'.$term.'%')
                ->orWhere('mobile', 'like', '%'.$term.'%')
                ->orWhere('city', 'like', '%'.$term.'%');
        });
    }

    public function scopeOfApplicableOn(Builder $query, ?string $applicableOn): Builder
    {
        if (! in_array($applicableOn, [self::APPLICABLE_SALES, self::APPLICABLE_PURCHASES, self::APPLICABLE_BOTH], true)) {
            return $query;
        }

        return $query->where('applicable_on', $applicableOn);
    }

    public function scopeForDeals(Builder $query, string $dealType): Builder
    {
        if ($dealType === self::APPLICABLE_SALES) {
            return $query->whereIn('applicable_on', [self::APPLICABLE_SALES, self::APPLICABLE_BOTH]);
        }

        if ($dealType === self::APPLICABLE_PURCHASES) {
            return $query->whereIn('applicable_on', [self::APPLICABLE_PURCHASES, self::APPLICABLE_BOTH]);
        }

        return $query;
    }

    public function scopeOfStatus(Builder $query, ?string $status): Builder
    {
        if (! in_array($status, [self::STATUS_ACTIVE, self::STATUS_INACTIVE], true)) {
            return $query;
        }

        return $query->where('status', $status);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function hasTransactions(): bool
    {
        foreach (['sales', 'purchases', 'broker_commissions', 'broker_payments', 'broker_ledger_adjustments'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'broker_id') && DB::table($table)->where('broker_id', $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
