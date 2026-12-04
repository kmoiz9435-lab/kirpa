<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerAdjustment extends Model
{
    public const BOOK_RECEIVABLE = 'receivable';
    public const BOOK_PAYABLE = 'payable';

    protected $fillable = [
        'party_id', 'book', 'direction', 'amount', 'adjustment_date',
        'reason', 'reference', 'user_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'adjustment_date' => 'date',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
