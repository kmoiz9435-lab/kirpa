<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cheque extends Model
{
    public const TYPE_RECEIVED = 'received';
    public const TYPE_ISSUED = 'issued';

    public const STATUS_PENDING = 'pending';
    public const STATUS_DEPOSITED = 'deposited';
    public const STATUS_CLEARED = 'cleared';
    public const STATUS_BOUNCED = 'bounced';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'cheque_number',
        'cheque_type',
        'party_id',
        'cash_account_id',
        'bank_name',
        'issue_date',
        'cheque_date',
        'amount',
        'status',
        'cleared_at',
        'bounced_reason',
        'notes',
        'user_id',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'cheque_date' => 'date',
        'amount' => 'decimal:2',
        'cleared_at' => 'datetime',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isDueOrOverdue(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_DEPOSITED], true)
            && $this->cheque_date !== null
            && $this->cheque_date->copy()->startOfDay()->lte(now()->startOfDay());
    }
}
