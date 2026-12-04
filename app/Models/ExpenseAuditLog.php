<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpenseAuditLog extends Model
{
    protected $fillable = ['expense_id', 'action', 'user_id', 'changes'];

    protected $casts = ['changes' => 'array'];

    public function expense(): BelongsTo { return $this->belongsTo(Expense::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
