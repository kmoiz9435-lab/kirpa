<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only history for every return create/update/cancel/approve action. */
class ReturnAuditLog extends Model
{
    protected $fillable = [
        'return_type',
        'return_id',
        'action',
        'user_id',
        'changes',
    ];

    protected $casts = [
        'changes' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject()
    {
        return $this->return_type === 'sale'
            ? SaleReturn::query()->find($this->return_id)
            : PurchaseReturn::query()->find($this->return_id);
    }
}
