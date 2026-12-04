<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchasePayment extends Model
{
    public const METHOD_CASH = 'cash';
    public const METHOD_CREDIT = 'credit';
    public const METHOD_ADJUSTMENT = 'adjustment';
    public const METHOD_BANK_TRANSFER = 'bank_transfer';
    public const METHOD_CHEQUE = 'cheque';
    public const METHOD_ONLINE = 'online';

    protected $fillable = [
        'purchase_id',
        'party_id',
        'amount',
        'payment_date',
        'method',
        'reference',
        'notes',
        'transaction_number',
        'account_id',
        'status',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
    ];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }
}
