<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Expense extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_CANCELLED = 'cancelled';

    public const METHOD_CASH = 'cash';
    public const METHOD_BANK = 'bank';

    protected $fillable = [
        'expense_number', 'expense_date', 'expense_category_id', 'title', 'amount',
        'payment_method', 'account_id', 'reference_number', 'description', 'attachment_path',
        'status', 'created_by', 'journal_entry_id',
    ];

    protected $casts = ['expense_date' => 'date', 'amount' => 'decimal:2'];

    public function category(): BelongsTo { return $this->belongsTo(ExpenseCategory::class, 'expense_category_id'); }
    public function account(): BelongsTo { return $this->belongsTo(CashAccount::class, 'account_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function journalEntry(): BelongsTo { return $this->belongsTo(JournalEntry::class, 'journal_entry_id'); }
    public function auditLogs(): HasMany { return $this->hasMany(ExpenseAuditLog::class); }

    public function isCancelled(): bool { return $this->status === self::STATUS_CANCELLED; }
}
