<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Party extends Model
{
    public const TYPE_CUSTOMER = 'customer';
    public const TYPE_SUPPLIER = 'supplier';
    public const TYPE_BOTH = 'both';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'party_code',
        'party_name',
        'party_type',
        'mobile',
        'whatsapp',
        'email',
        'address',
        'city',
        'opening_receivable',
        'opening_payable',
        'notes',
        'status',
    ];

    protected $casts = [
        'opening_receivable' => 'decimal:2',
        'opening_payable' => 'decimal:2',
    ];

    /**
     * Generate the next human-readable, unique party code. The unique index
     * on `party_code` remains the final guard against concurrent duplicates.
     */
    public static function generateCode(): string
    {
        $next = (int) (static::query()->max('id') ?? 0) + 1;

        while (static::query()->where('party_code', sprintf('PTY-%05d', $next))->exists()) {
            $next++;
        }

        return sprintf('PTY-%05d', $next);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($term) {
            $builder->where('party_name', 'like', '%'.$term.'%')
                ->orWhere('party_code', 'like', '%'.$term.'%')
                ->orWhere('mobile', 'like', '%'.$term.'%');
        });
    }

    public function scopeOfType(Builder $query, ?string $type): Builder
    {
        if (! in_array($type, [self::TYPE_CUSTOMER, self::TYPE_SUPPLIER, self::TYPE_BOTH], true)) {
            return $query;
        }

        return $query->where('party_type', $type);
    }

    public function scopeOfStatus(Builder $query, ?string $status): Builder
    {
        if (! in_array($status, [self::STATUS_ACTIVE, self::STATUS_INACTIVE], true)) {
            return $query;
        }

        return $query->where('status', $status);
    }

    /**
     * Sales, purchases and payments are not built yet. When those modules add
     * their tables this guard automatically starts protecting linked parties,
     * without creating any records of its own.
     */
    public function hasTransactions(): bool
    {
        foreach (['sales', 'purchase_bills', 'purchases', 'payments', 'purchase_payments', 'sale_payments', 'party_ledger_entries', 'sale_items', 'purchase_items'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('party_id', $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
