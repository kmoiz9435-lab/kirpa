<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashBookClosing extends Model
{
    public const STATUS_CLOSED = 'closed';
    public const STATUS_REOPENED = 'reopened';

    protected $fillable = [
        'closing_number',
        'closing_date',
        'opening_cash',
        'cash_in',
        'cash_out',
        'expected_cash',
        'actual_cash',
        'cash_difference',
        'opening_bank',
        'bank_in',
        'bank_out',
        'expected_bank',
        'actual_bank',
        'bank_difference',
        'opening_total',
        'total_in',
        'total_out',
        'expected_total',
        'actual_total',
        'total_difference',
        'transaction_count',
        'account_snapshots',
        'module_summary',
        'denominations',
        'notes',
        'status',
        'closed_by',
        'closed_at',
        'reopened_by',
        'reopened_at',
        'reopen_reason',
    ];

    protected $casts = [
        'closing_date' => 'date',
        'opening_cash' => 'decimal:2',
        'cash_in' => 'decimal:2',
        'cash_out' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'actual_cash' => 'decimal:2',
        'cash_difference' => 'decimal:2',
        'opening_bank' => 'decimal:2',
        'bank_in' => 'decimal:2',
        'bank_out' => 'decimal:2',
        'expected_bank' => 'decimal:2',
        'actual_bank' => 'decimal:2',
        'bank_difference' => 'decimal:2',
        'opening_total' => 'decimal:2',
        'total_in' => 'decimal:2',
        'total_out' => 'decimal:2',
        'expected_total' => 'decimal:2',
        'actual_total' => 'decimal:2',
        'total_difference' => 'decimal:2',
        'account_snapshots' => 'array',
        'module_summary' => 'array',
        'denominations' => 'array',
        'closed_at' => 'datetime',
        'reopened_at' => 'datetime',
    ];

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function reopenedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function scopeClosed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_CLOSED);
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public static function generateClosingNumber(): string
    {
        $next = (int) (static::query()->max('id') ?? 0) + 1;

        while (static::query()->where('closing_number', sprintf('CLS-%05d', $next))->exists()) {
            $next++;
        }

        return sprintf('CLS-%05d', $next);
    }
}
