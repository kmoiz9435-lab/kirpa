<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BrokerCommission extends Model
{
    public const SOURCE_SALE = 'sale';
    public const SOURCE_PURCHASE = 'purchase';
    public const SOURCE_MANUAL = 'manual';

    public const PAYMENT_UNPAID = 'unpaid';
    public const PAYMENT_PARTIAL = 'partial';
    public const PAYMENT_PAID = 'paid';

    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'commission_number',
        'broker_id',
        'source_type',
        'sale_id',
        'purchase_id',
        'party_id',
        'commission_date',
        'deal_amount',
        'deal_quantity',
        'commission_type',
        'commission_rate',
        'commission_amount',
        'paid_amount',
        'due_amount',
        'payment_status',
        'status',
        'version',
        'journal_entry_id',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'commission_date' => 'date',
        'deal_amount' => 'decimal:2',
        'deal_quantity' => 'decimal:3',
        'commission_rate' => 'decimal:4',
        'commission_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'due_amount' => 'decimal:2',
        'version' => 'integer',
    ];

    public function broker(): BelongsTo
    {
        return $this->belongsTo(Broker::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(BrokerPaymentAllocation::class, 'broker_commission_id');
    }

    public function isConfirmed(): bool
    {
        return $this->status === self::STATUS_CONFIRMED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function sourceLabel(): string
    {
        return match ($this->source_type) {
            self::SOURCE_SALE => 'Sale',
            self::SOURCE_PURCHASE => 'Purchase',
            default => 'Manual',
        };
    }

    public function sourceInvoiceNumber(): string
    {
        if ($this->source_type === self::SOURCE_SALE) {
            return $this->sale?->invoice_number ?? '—';
        }

        if ($this->source_type === self::SOURCE_PURCHASE) {
            return $this->purchase?->invoice_number ?? '—';
        }

        return $this->commission_number;
    }

    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_CONFIRMED);
    }

    public function scopeBetweenDates(Builder $query, ?string $from, ?string $to): Builder
    {
        if ($from) {
            $query->whereDate('commission_date', '>=', $from);
        }

        if ($to) {
            $query->whereDate('commission_date', '<=', $to);
        }

        return $query;
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($term) {
            $builder->where('commission_number', 'like', '%'.$term.'%')
                ->orWhere('notes', 'like', '%'.$term.'%')
                ->orWhereHas('broker', fn (Builder $b) => $b
                    ->where('broker_name', 'like', '%'.$term.'%')
                    ->orWhere('broker_code', 'like', '%'.$term.'%'))
                ->orWhereHas('sale', fn (Builder $s) => $s->where('invoice_number', 'like', '%'.$term.'%'))
                ->orWhereHas('purchase', fn (Builder $p) => $p->where('invoice_number', 'like', '%'.$term.'%'));
        });
    }

    public static function generateNumber(): string
    {
        $next = (int) (static::query()->max('id') ?? 0) + 1;

        while (static::query()->where('commission_number', sprintf('COM-%05d', $next))->exists()) {
            $next++;
        }

        return sprintf('COM-%05d', $next);
    }
}
