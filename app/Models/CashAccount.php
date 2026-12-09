<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashAccount extends Model
{
    public const TYPE_CASH = 'cash';
    public const TYPE_BANK = 'bank';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'account_name',
        'account_type',
        'opening_balance',
        'account_number',
        'bank_name',
        'status',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
    ];

    public function receivedPayments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    public function madePayments(): HasMany
    {
        return $this->hasMany(PurchasePayment::class);
    }

    public function brokerPayments(): HasMany
    {
        return $this->hasMany(BrokerPayment::class, 'account_id');
    }
}
