<?php

namespace App\Services;

use App\Models\LedgerAdjustment;
use App\Models\Party;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\StockMovement;
use Illuminate\Support\Collection;

/**
 * Party ledger is derived from real source records; no duplicate postings are
 * created. Receivable and payable are separate books with their own running
 * balances, so a party with both roles never mixes the two sides.
 */
class LedgerService
{
    public const BOOK_RECEIVABLE = 'receivable';
    public const BOOK_PAYABLE = 'payable';

    public function __construct(
        private readonly PartyLedgerService $parties,
        private readonly CashAccountService $accounts,
    ) {
    }

    public function labels(): array
    {
        return [
            'opening' => 'Opening Balance',
            'sale' => 'Sales Invoice',
            'purchase' => 'Purchase Invoice',
            'receipt' => 'Customer Payment Received',
            'payment' => 'Supplier Payment Paid',
            'sale_return' => 'Sales Return',
            'purchase_return' => 'Purchase Return',
            'adjustment' => 'Manual Adjustment',
        ];
    }

    public function summary(Party $party): array
    {
        $base = $this->parties->summary($party);

        $adjustments = LedgerAdjustment::query()->where('party_id', $party->id)->get();
        $delta = function (string $book) use ($adjustments) {
            return $adjustments->where('book', $book)->sum(function (LedgerAdjustment $row) {
                return ($row->direction === 'increase' ? 1 : -1) * (float) $row->amount;
            });
        };

        $receivableDelta = (float) $delta(self::BOOK_RECEIVABLE);
        $payableDelta = (float) $delta(self::BOOK_PAYABLE);
        $receivable = round($base['current_receivable'] + $receivableDelta, 2);
        $payable = round($base['current_payable'] + $payableDelta, 2);

        $saleReturns = SaleReturn::query()->approved()->where('party_id', $party->id)
            ->selectRaw('COALESCE(SUM(return_amount), 0) AS total, COALESCE(SUM(adjustment_amount), 0) AS adjusted')
            ->first();
        $purchaseReturns = PurchaseReturn::query()->approved()->where('party_id', $party->id)
            ->selectRaw('COALESCE(SUM(return_amount), 0) AS total, COALESCE(SUM(adjustment_amount), 0) AS adjusted')
            ->first();

        return array_merge($base, [
            'adjustments_receivable' => $receivableDelta,
            'adjustments_payable' => $payableDelta,
            'current_receivable' => $receivable,
            'current_payable' => $payable,
            'net_balance' => round($receivable - $payable, 2),
            'sales_returns_total' => round((float) ($saleReturns->total ?? 0), 2),
            'sales_returns_adjusted' => round((float) ($saleReturns->adjusted ?? 0), 2),
            'purchase_returns_total' => round((float) ($purchaseReturns->total ?? 0), 2),
            'purchase_returns_adjusted' => round((float) ($purchaseReturns->adjusted ?? 0), 2),
        ]);
    }

    /**
     * Chronological rows with running balances. Filtering happens after the
     * running balances are calculated so earlier activity is never discarded.
     */
    public function transactions(
        Party $party,
        ?string $book = null,
        ?string $from = null,
        ?string $to = null,
        ?string $type = null,
        ?string $search = null
    ): Collection {
        $rows = collect();

        if ($book !== self::BOOK_PAYABLE && (float) $party->opening_receivable != 0) {
            $rows->push($this->row(
                $party, self::BOOK_RECEIVABLE, 'opening', '0000-00-00',
                $party->created_at?->format('Y-m-d'),
                'Opening receivable balance', (float) $party->opening_receivable, 0,
                'Opening balance'
            ));
        }

        if ($book !== self::BOOK_RECEIVABLE && (float) $party->opening_payable != 0) {
            $rows->push($this->row(
                $party, self::BOOK_PAYABLE, 'opening', '0000-00-00',
                $party->created_at?->format('Y-m-d'),
                'Opening payable balance', 0, (float) $party->opening_payable,
                'Opening balance'
            ));
        }

        if ($book !== self::BOOK_PAYABLE) {
            foreach (Sale::query()->where('party_id', $party->id)->where('status', 'confirmed')->get() as $sale) {
                $rows->push($this->row(
                    $party, self::BOOK_RECEIVABLE, 'sale', $sale->sale_date?->format('Y-m-d'),
                    $sale->sale_date?->format('Y-m-d'),
                    'Sales Invoice '.$sale->invoice_number, (float) $sale->grand_total, 0,
                    $sale->invoice_number, $sale->id
                ));
            }

            $receipts = SalePayment::query()
                ->whereHas('sale', fn ($query) => $query->where('status', 'confirmed'))
                ->where('party_id', $party->id)
                ->where('method', 'not like', 'refund%')
                ->where('method', 'not like', 'credit_%')
                ->get();

            foreach ($receipts as $payment) {
                $rows->push($this->row(
                    $party, self::BOOK_RECEIVABLE, 'receipt', $payment->payment_date?->format('Y-m-d'),
                    $payment->payment_date?->format('Y-m-d'),
                    'Payment received for '.($payment->sale?->invoice_number ?? 'sale'),
                    0, (float) $payment->amount,
                    $payment->transaction_number ?: $payment->reference, $payment->id
                ));
            }

            foreach (SaleReturn::query()->approved()->where('party_id', $party->id)->get() as $return) {
                // Cash/bank refunds move cash, not the receivable: the row is
                // shown for completeness with zero ledger effect.
                $effect = $return->isAdjustment() ? (float) $return->adjustment_amount : 0;
                $rows->push($this->row(
                    $party, self::BOOK_RECEIVABLE, 'sale_return', $return->return_date?->format('Y-m-d'),
                    $return->return_date?->format('Y-m-d'),
                    'Sales Return '.$return->return_number.' — '.$return->settlementLabel()
                        .' ('.number_format((float) $return->return_amount, 2).')',
                    0, $effect, $return->return_number, $return->id
                ));
            }
        }

        if ($book !== self::BOOK_RECEIVABLE) {
            foreach (Purchase::query()->where('party_id', $party->id)->where('status', 'confirmed')->get() as $purchase) {
                $rows->push($this->row(
                    $party, self::BOOK_PAYABLE, 'purchase', $purchase->purchase_date?->format('Y-m-d'),
                    $purchase->purchase_date?->format('Y-m-d'),
                    'Purchase Invoice '.$purchase->invoice_number, 0, (float) $purchase->grand_total,
                    $purchase->invoice_number, $purchase->id
                ));
            }

            $payments = PurchasePayment::query()
                ->whereHas('purchase', fn ($query) => $query->where('status', 'confirmed'))
                ->where('party_id', $party->id)
                ->where('method', 'not like', 'refund%')
                ->where('method', 'not like', 'credit_%')
                ->get();

            foreach ($payments as $payment) {
                $rows->push($this->row(
                    $party, self::BOOK_PAYABLE, 'payment', $payment->payment_date?->format('Y-m-d'),
                    $payment->payment_date?->format('Y-m-d'),
                    'Payment made for '.($payment->purchase?->invoice_number ?? 'purchase'),
                    (float) $payment->amount, 0,
                    $payment->transaction_number ?: $payment->reference, $payment->id
                ));
            }

            foreach (PurchaseReturn::query()->approved()->where('party_id', $party->id)->get() as $return) {
                $effect = $return->isAdjustment() ? (float) $return->adjustment_amount : 0;
                $rows->push($this->row(
                    $party, self::BOOK_PAYABLE, 'purchase_return', $return->return_date?->format('Y-m-d'),
                    $return->return_date?->format('Y-m-d'),
                    'Purchase Return '.$return->return_number.' — '.$return->settlementLabel()
                        .' ('.number_format((float) $return->return_amount, 2).')',
                    $effect, 0, $return->return_number, $return->id
                ));
            }
        }

        foreach (LedgerAdjustment::query()->where('party_id', $party->id)->get() as $adjustment) {
            if ($book && $adjustment->book !== $book) {
                continue;
            }

            $increase = $adjustment->direction === 'increase';
            $debit = $adjustment->book === self::BOOK_RECEIVABLE ? ($increase ? (float) $adjustment->amount : 0) : ($increase ? 0 : (float) $adjustment->amount);
            $credit = $adjustment->book === self::BOOK_PAYABLE ? ($increase ? (float) $adjustment->amount : 0) : ($increase ? 0 : (float) $adjustment->amount);

            $rows->push($this->row(
                $party, $adjustment->book, 'adjustment', $adjustment->adjustment_date?->format('Y-m-d'),
                $adjustment->adjustment_date?->format('Y-m-d'),
                'Manual adjustment: '.$adjustment->reason, $debit, $credit,
                $adjustment->reference ?: 'ADJ-'.$adjustment->id, $adjustment->id
            ));
        }

        $rows = $rows->sortBy(function (array $row) {
            return [$row['date_key'], $row['type'] === 'opening' ? 0 : 1, $row['id'] ?? 0, $row['description']];
        })->values();

        $balances = [self::BOOK_RECEIVABLE => 0.0, self::BOOK_PAYABLE => 0.0];

        $rows = $rows->map(function (array $row) use (&$balances) {
            if ($row['book'] === self::BOOK_RECEIVABLE) {
                $balances[self::BOOK_RECEIVABLE] += $row['debit'] - $row['credit'];
            } else {
                $balances[self::BOOK_PAYABLE] += $row['credit'] - $row['debit'];
            }
            $row['running_balance'] = round($balances[$row['book']], 2);

            return $row;
        });

        return $rows->filter(function (array $row) use ($from, $to, $type, $search, $book) {
            if ($book && $row['book'] !== $book) return false;
            if ($from && $row['date_key'] !== '0000-00-00' && $row['date_key'] < $from) return false;
            if ($to && $row['date_key'] > $to) return false;
            if ($type && $row['type'] !== $type) return false;
            if ($search && stripos($row['description'].' '.$row['transaction_id'].' '.$row['reference'], $search) === false) return false;

            return true;
        })->values();
    }

    public function statement(Party $party, string $book, ?string $from, ?string $to): array
    {
        $isCombined = $book === 'all';
        $all = $this->transactions($party, $isCombined ? null : $book);

        $opening = 0.0;
        foreach ($all as $row) {
            if ($from && $row['date_key'] !== '0000-00-00' && $row['date_key'] >= $from) {
                continue;
            }
            if ($to && $row['date_key'] > $to) {
                continue;
            }
            $opening += ($isCombined || $book === self::BOOK_RECEIVABLE)
                ? $row['debit'] - $row['credit']
                : $row['credit'] - $row['debit'];
        }

        $running = round($opening, 2);
        $rows = $all->filter(function (array $row) use ($from, $to) {
            // The opening row belongs to the opening balance, not the period.
            if ($from && $row['date_key'] === '0000-00-00') return false;
            if ($from && $row['date_key'] < $from) return false;
            if ($to && $row['date_key'] > $to) return false;

            return true;
        })->map(function (array $row) use ($isCombined, $book, &$running) {
            if ($isCombined) {
                $running = round($running + $row['debit'] - $row['credit'], 2);
                $row['running_balance'] = $running;
            }
            return $row;
        })->values();

        $totalDebit = (float) $rows->sum('debit');
        $totalCredit = (float) $rows->sum('credit');
        $closing = round($opening + (($isCombined || $book === self::BOOK_RECEIVABLE)
            ? $totalDebit - $totalCredit
            : $totalCredit - $totalDebit), 2);

        return [
            'book' => $book, 'rows' => $rows, 'opening' => round($opening, 2),
            'total_debit' => round($totalDebit, 2), 'total_credit' => round($totalCredit, 2),
            'closing' => $closing,
        ];
    }

    public function totals(): array
    {
        $receivables = 0.0;
        $payables = 0.0;
        $sales = 0.0;
        $purchases = 0.0;
        $received = 0.0;
        $paid = 0.0;

        foreach (Party::query()->get() as $party) {
            $summary = $this->summary($party);
            $receivables += $summary['current_receivable'];
            $payables += $summary['current_payable'];
            $sales += $summary['total_sales'];
            $purchases += $summary['total_purchases'];
            $received += $summary['total_received'];
            $paid += $summary['total_paid'];
        }

        $cash = $this->accounts->totals();

        return [
            'receivables' => round($receivables, 2),
            'payables' => round($payables, 2),
            'cash' => round(\App\Models\CashAccount::query()
                ->where('account_type', \App\Models\CashAccount::TYPE_CASH)->get()
                ->sum(fn ($account) => $this->accounts->balance($account)), 2),
            'bank' => $cash['bank_balance'],
            'sales' => round($sales, 2),
            'purchases' => round($purchases, 2),
            'received' => round($received, 2),
            'paid' => round($paid, 2),
        ];
    }

    private function row(
        Party $party, string $book, string $type, ?string $dateKey, ?string $displayDate,
        string $description, float $debit, float $credit, ?string $reference, ?int $id = null
    ): array {
        return [
            'party_id' => $party->id,
            'book' => $book,
            'type' => $type,
            'date_key' => $dateKey ?: '0000-00-00',
            'date' => $displayDate ?: $dateKey ?: '—',
            'transaction_id' => strtoupper(substr($type, 0, 3)).'-'.($id ?? 'OPEN'),
            'description' => $description,
            'debit' => round($debit, 2),
            'credit' => round($credit, 2),
            'reference' => $reference,
            'id' => $id ?? 0,
        ];
    }
}
