<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashBookEntry extends Model
{
    public const TYPE_IN = 'in';
    public const TYPE_OUT = 'out';
    public const TYPE_TRANSFER = 'transfer';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'voucher_number',
        'entry_date',
        'entry_type',
        'account_id',
        'to_account_id',
        'amount',
        'method',
        'category',
        'title',
        'reference',
        'notes',
        'chart_account_id',
        'journal_entry_id',
        'status',
        'created_by',
        'cancelled_by',
        'cancelled_at',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'amount' => 'decimal:2',
        'cancelled_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'account_id');
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'to_account_id');
    }

    public function chartAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'chart_account_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isTransfer(): bool
    {
        return $this->entry_type === self::TYPE_TRANSFER;
    }

    public function typeLabel(): string
    {
        return match ($this->entry_type) {
            self::TYPE_IN => 'Cash/Bank In',
            self::TYPE_OUT => 'Cash/Bank Out',
            self::TYPE_TRANSFER => 'Account Transfer',
            default => ucfirst((string) $this->entry_type),
        };
    }

    public static function generateVoucherNumber(): string
    {
        $next = (int) (static::query()->max('id') ?? 0) + 1;

        while (static::query()->where('voucher_number', sprintf('CBK-%05d', $next))->exists()) {
            $next++;
        }

        return sprintf('CBK-%05d', $next);
    }
}
