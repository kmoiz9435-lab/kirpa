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
use Illuminate\Support\Collection;

/**
 * Party ledger is derived from real source records; no duplicate postings are
 * created. Receivable and payable are separate books by default, while a
 * combined ('all') view computes the net running balance across both sides.
 */
class LedgerService
{
    public const BOOK_RECEIVABLE = 'receivable';
    public const BOOK_PAYABLE = 'payable';
    public const BOOK_ALL = 'all';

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

    public static function formatBalance(float $amount): string
    {
        if (abs($amount) < 0.005) {
            return '0.00';
        }

        return $amount < 0
            ? '('.number_format(abs($amount), 2).')'
            : number_format($amount, 2);
    }

    public static function formatDrCr(float $amount): string
    {
        if (abs($amount) < 0.005) {
            return '0.00';
        }

        return $amount < 0
            ? number_format(abs($amount), 2).' Cr'
            : number_format($amount, 2).' Dr';
    }

    public static function formatWeight(?float $weight): string
    {
        if ($weight === null || abs($weight) < 0.0005) {
            return '';
        }

        $rounded3 = round($weight, 3);
        $hasThousandths = abs($rounded3 - round($rounded3, 2)) >= 0.0005;

        return number_format($rounded3, $hasThousandths ? 3 : 2);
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
                null,
                'Opening receivable balance', (float) $party->opening_receivable, 0,
                'Opening balance',
                null,
                [
                    'detail' => 'Opening Balance',
                    'sub_detail' => 'Opening receivable balance',
                    'display_date' => '',
                    'created_at_sort' => '',
                ]
            ));
        }

        if ($book !== self::BOOK_RECEIVABLE && (float) $party->opening_payable != 0) {
            $rows->push($this->row(
                $party, self::BOOK_PAYABLE, 'opening', '0000-00-00',
                null,
                'Opening payable balance', 0, (float) $party->opening_payable,
                'Opening balance',
                null,
                [
                    'detail' => 'Opening Balance',
                    'sub_detail' => 'Opening payable balance',
                    'display_date' => '',
                ]
            ));
        }

        if ($book !== self::BOOK_PAYABLE) {
            $sales = Sale::query()
                ->with(['items.product.unit', 'broker'])
                ->where('party_id', $party->id)
                ->where('status', 'confirmed')
                ->get();

            foreach ($sales as $sale) {
                $rows->push($this->buildInvoiceRow($party, $sale, 'sale', self::BOOK_RECEIVABLE));
            }

            $receipts = SalePayment::query()
                ->with(['sale', 'account'])
                ->where(function ($q) {
                    $q->whereNull('sale_id')
                        ->orWhereHas('sale', fn ($query) => $query->where('status', 'confirmed'));
                })
                ->where('party_id', $party->id)
                ->where('method', 'not like', 'refund%')
                ->where('method', 'not like', 'credit_%')
                ->get();

            foreach ($receipts as $payment) {
                $rows->push($this->buildPaymentRow($party, $payment, 'receipt', self::BOOK_RECEIVABLE));
            }

            $saleReturns = SaleReturn::query()
                ->with(['items.product', 'sale'])
                ->approved()
                ->where('party_id', $party->id)
                ->get();

            foreach ($saleReturns as $return) {
                // Cash/bank refunds move cash, not the receivable: the row is
                // shown for completeness with zero ledger effect.
                $effect = $return->isAdjustment() ? (float) $return->adjustment_amount : 0;
                $productNames = $return->items->map(fn ($item) => $item->product?->product_name)->filter()->unique()->implode(', ');
                $detail = ($productNames !== '' ? $productNames.' ' : '').'Sales Return '.$return->return_number;

                $rows->push($this->row(
                    $party, self::BOOK_RECEIVABLE, 'sale_return', $return->return_date?->format('Y-m-d'),
                    $return->return_date?->format('Y-m-d'),
                    'Sales Return '.$return->return_number.' — '.$return->settlementLabel()
                        .' ('.number_format((float) $return->return_amount, 2).')',
                    0, $effect, $return->return_number, $return->id,
                    [
                        'detail' => $detail,
                        'sub_detail' => $return->settlementLabel().' · '.number_format((float) $return->return_amount, 2),
                        'url' => route('sales-returns.show', $return),
                        'created_at_sort' => $return->created_at?->format('Y-m-d H:i:s') ?? '',
                    ]
                ));
            }
        }

        if ($book !== self::BOOK_RECEIVABLE) {
            $purchases = Purchase::query()
                ->with(['items.product.unit', 'broker'])
                ->where('party_id', $party->id)
                ->where('status', 'confirmed')
                ->get();

            foreach ($purchases as $purchase) {
                $rows->push($this->buildInvoiceRow($party, $purchase, 'purchase', self::BOOK_PAYABLE));
            }

            $payments = PurchasePayment::query()
                ->with(['purchase', 'account'])
                ->where(function ($q) {
                    $q->whereNull('purchase_id')
                        ->orWhereHas('purchase', fn ($query) => $query->where('status', 'confirmed'));
                })
                ->where('party_id', $party->id)
                ->where('method', 'not like', 'refund%')
                ->where('method', 'not like', 'credit_%')
                ->get();

            foreach ($payments as $payment) {
                $rows->push($this->buildPaymentRow($party, $payment, 'payment', self::BOOK_PAYABLE));
            }

            $purchaseReturns = PurchaseReturn::query()
                ->with(['items.product', 'purchase'])
                ->approved()
                ->where('party_id', $party->id)
                ->get();

            foreach ($purchaseReturns as $return) {
                $effect = $return->isAdjustment() ? (float) $return->adjustment_amount : 0;
                $productNames = $return->items->map(fn ($item) => $item->product?->product_name)->filter()->unique()->implode(', ');
                $detail = ($productNames !== '' ? $productNames.' ' : '').'Purchase Return '.$return->return_number;

                $rows->push($this->row(
                    $party, self::BOOK_PAYABLE, 'purchase_return', $return->return_date?->format('Y-m-d'),
                    $return->return_date?->format('Y-m-d'),
                    'Purchase Return '.$return->return_number.' — '.$return->settlementLabel()
                        .' ('.number_format((float) $return->return_amount, 2).')',
                    $effect, 0, $return->return_number, $return->id,
                    [
                        'detail' => $detail,
                        'sub_detail' => $return->settlementLabel().' · '.number_format((float) $return->return_amount, 2),
                        'url' => route('purchase-returns.show', $return),
                        'created_at_sort' => $return->created_at?->format('Y-m-d H:i:s') ?? '',
                    ]
                ));
            }
        }

        foreach (LedgerAdjustment::query()->where('party_id', $party->id)->get() as $adjustment) {
            if ($book && $book !== self::BOOK_ALL && $adjustment->book !== $book) {
                continue;
            }

            $increase = $adjustment->direction === 'increase';
            $debit = $adjustment->book === self::BOOK_RECEIVABLE ? ($increase ? (float) $adjustment->amount : 0) : ($increase ? 0 : (float) $adjustment->amount);
            $credit = $adjustment->book === self::BOOK_PAYABLE ? ($increase ? (float) $adjustment->amount : 0) : ($increase ? 0 : (float) $adjustment->amount);

            $rows->push($this->row(
                $party, $adjustment->book, 'adjustment', $adjustment->adjustment_date?->format('Y-m-d'),
                $adjustment->adjustment_date?->format('Y-m-d'),
                'Manual adjustment: '.$adjustment->reason, $debit, $credit,
                $adjustment->reference ?: 'ADJ-'.$adjustment->id, $adjustment->id,
                [
                    'detail' => $adjustment->reason,
                    'sub_detail' => 'Manual adjustment ('.ucfirst($adjustment->book).' '.$adjustment->direction.')',
                    'created_at_sort' => $adjustment->created_at?->format('Y-m-d H:i:s') ?? '',
                ]
            ));
        }

        $rows = $rows->sortBy(function (array $row) {
            return [
                $row['date_key'],
                $row['type'] === 'opening' ? 0 : 1,
                $row['created_at_sort'] ?? '',
                $row['id'] ?? 0,
                $row['description'],
            ];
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
            if ($book && $book !== self::BOOK_ALL && $row['book'] !== $book) {
                return false;
            }
            if ($from && $row['date_key'] !== '0000-00-00' && $row['date_key'] < $from) {
                return false;
            }
            if ($to && $row['date_key'] > $to) {
                return false;
            }
            if ($type && $row['type'] !== $type) {
                return false;
            }
            if ($search && stripos($this->searchableText($row), $search) === false) {
                return false;
            }

            return true;
        })->values();
    }

    /**
     * Build a full detailed statement / ledger dataset for a party.
     * Supports combined ('all'), 'receivable', and 'payable' books, expands
     * multi-item invoices cleanly, groups Pending / Unpaid Soda rows when
     * enabled, and computes exact running balances across every row.
     */
    public function statement(
        Party $party,
        string $book,
        ?string $from,
        ?string $to,
        bool $groupPending = true,
        ?string $type = null,
        ?string $search = null
    ): array {
        $isCombined = $book === self::BOOK_ALL;
        $all = $this->transactions($party, $isCombined ? null : $book);

        $opening = 0.0;
        foreach ($all as $row) {
            $isOpeningRow = $row['date_key'] === '0000-00-00';
            $beforeFrom = $from !== null && ! $isOpeningRow && $row['date_key'] < $from;

            if (! $isOpeningRow && ! $beforeFrom) {
                continue;
            }
            if ($to && ! $isOpeningRow && $row['date_key'] > $to) {
                continue;
            }

            $opening += ($isCombined || $book === self::BOOK_RECEIVABLE)
                ? $row['debit'] - $row['credit']
                : $row['credit'] - $row['debit'];
        }
        $opening = round($opening, 2);

        $periodRows = $all->filter(function (array $row) use ($from, $to) {
            // Opening balance is handled explicitly as the starting balance row.
            if ($row['date_key'] === '0000-00-00') {
                return false;
            }
            if ($from && $row['date_key'] < $from) {
                return false;
            }
            if ($to && $row['date_key'] > $to) {
                return false;
            }

            return true;
        })->values();

        $expanded = $this->expandDetailedRows($periodRows);

        if ($groupPending) {
            $regularRows = $expanded->filter(fn (array $row) => empty($row['is_pending_soda']))->values();
            $pendingRows = $expanded->filter(fn (array $row) => ! empty($row['is_pending_soda']))->values();
        } else {
            $regularRows = $expanded->values();
            $pendingRows = collect();
        }

        $running = $opening;
        $applyRunning = function (array $row) use (&$running, $isCombined, $book): array {
            $delta = ($isCombined || $book === self::BOOK_RECEIVABLE)
                ? ($row['debit'] - $row['credit'])
                : ($row['credit'] - $row['debit']);
            $running = round($running + $delta, 2);
            $row['running_balance'] = $running;

            return $row;
        };

        $regularRows = $regularRows->map($applyRunning)->values();
        $regularClosing = $running;
        $pendingRows = $pendingRows->map($applyRunning)->values();

        $allPeriodRows = $regularRows->concat($pendingRows)->values();

        $filterMatches = function (array $row) use ($type, $search): bool {
            if ($type && $row['type'] !== $type) {
                return false;
            }
            if ($search && stripos($this->searchableText($row), $search) === false) {
                return false;
            }

            return true;
        };

        if ($type || $search) {
            $regularRows = $regularRows->filter($filterMatches)->values();
            $pendingRows = $pendingRows->filter($filterMatches)->values();
            $filteredRows = $allPeriodRows->filter($filterMatches)->values();
        } else {
            $filteredRows = $allPeriodRows;
        }

        $totalDebit = round((float) $filteredRows->sum('debit'), 2);
        $totalCredit = round((float) $filteredRows->sum('credit'), 2);
        $closing = ($type || $search)
            ? round(($isCombined || $book === self::BOOK_RECEIVABLE)
                ? ($totalDebit - $totalCredit)
                : ($totalCredit - $totalDebit), 2)
            : $running;

        return [
            'book' => $book,
            'is_combined' => $isCombined,
            'rows' => $filteredRows,
            'regular_rows' => $regularRows,
            'pending_rows' => $pendingRows,
            'opening' => $opening,
            'regular_closing' => $regularClosing,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'pending_debit' => round((float) $pendingRows->sum('debit'), 2),
            'pending_credit' => round((float) $pendingRows->sum('credit'), 2),
            'closing' => $closing,
            'has_sub_filter' => (bool) ($type || $search),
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

    private function buildInvoiceRow(Party $party, Sale|Purchase $invoice, string $kind, string $book): array
    {
        $isSale = $kind === 'sale';
        $date = $isSale ? $invoice->sale_date : $invoice->purchase_date;
        $items = $invoice->items ?? collect();

        $lineItems = $items->map(function ($item) use ($isSale) {
            $unit = $item->unit_name ?: ($item->product?->unit?->short_name ?? '');

            return [
                'product_name' => $item->product?->product_name ?? 'Item',
                'weight' => round((float) $item->quantity, 3),
                'unit_name' => $unit,
                'rate' => round((float) ($isSale ? $item->sale_price : $item->purchase_price), 2),
                'discount' => round((float) ($item->discount ?? 0), 2),
                'total' => round((float) $item->total, 2),
            ];
        })->values()->all();

        $productNames = collect($lineItems)->pluck('product_name')->filter()->unique()->implode(', ');
        $kindLabel = $isSale ? 'Sale' : 'Purchase';
        $detailBase = $productNames !== '' ? $productNames.' '.$kindLabel : ($isSale ? 'Sales Invoice' : 'Purchase Invoice');
        $notesText = trim((string) ($invoice->notes ?? ''));
        $detail = $notesText !== '' ? $detailBase.' — '.$notesText : $detailBase;

        $firstItem = $lineItems[0] ?? null;
        $singleItem = count($lineItems) === 1 ? $firstItem : null;
        $totalWeight = count($lineItems) > 0 ? round((float) collect($lineItems)->sum('weight'), 3) : null;
        $uniqueUnits = collect($lineItems)->pluck('unit_name')->filter()->unique();
        $unitName = $uniqueUnits->count() === 1 ? $uniqueUnits->first() : ($singleItem['unit_name'] ?? null);

        $freight = round((float) ($invoice->freight_charges ?? 0), 2);
        $other = round((float) ($invoice->other_charges ?? 0), 2);
        $invoiceDiscount = round((float) ($invoice->discount_amount ?? 0), 2);
        $itemDiscount = $singleItem ? (float) $singleItem['discount'] : 0.0;

        $metaParts = [($isSale ? 'Sales Invoice ' : 'Purchase Invoice ').$invoice->invoice_number];
        if ($invoice->broker) {
            $metaParts[] = 'Broker: '.$invoice->broker->broker_name;
        }
        if ($itemDiscount > 0) {
            $metaParts[] = 'Item disc: '.number_format($itemDiscount, 2);
        }
        if ($invoiceDiscount > 0) {
            $metaParts[] = 'Inv disc: '.number_format($invoiceDiscount, 2);
        }
        if ($freight + $other > 0) {
            $metaParts[] = 'Charges: '.number_format($freight + $other, 2);
        }
        if ($invoice->payment_status === 'partial') {
            $metaParts[] = 'Partial (Due: '.number_format((float) $invoice->due_amount, 2).')';
        }

        $isUnpaid = $invoice->payment_status === 'unpaid'
            && (float) $invoice->paid_amount <= 0.001
            && (float) ($invoice->returned_amount ?? 0) <= 0.001;
        $isPendingSoda = (bool) $invoice->is_pending_soda || $isUnpaid;

        $grandTotal = (float) $invoice->grand_total;

        return $this->row(
            $party,
            $book,
            $kind,
            $date?->format('Y-m-d'),
            $date?->format('Y-m-d'),
            ($isSale ? 'Sales Invoice ' : 'Purchase Invoice ').$invoice->invoice_number,
            $isSale ? $grandTotal : 0.0,
            $isSale ? 0.0 : $grandTotal,
            $invoice->invoice_number,
            $invoice->id,
            [
                'invoice_no' => $invoice->invoice_number,
                'detail' => $detail,
                'detail_base' => $detailBase,
                'notes' => $notesText,
                'sub_detail' => implode(' · ', $metaParts),
                'url' => $isSale ? route('sales.show', $invoice) : route('purchases.show', $invoice),
                'truck_no' => $invoice->truck_no ? trim((string) $invoice->truck_no) : null,
                'credit_days' => $invoice->credit_days !== null ? (int) $invoice->credit_days : null,
                'due_date' => $invoice->due_date?->format('Y-m-d'),
                'due_date_short' => $invoice->due_date?->format('d-M'),
                'weight' => $totalWeight,
                'unit_name' => $unitName,
                'rate' => $singleItem ? $singleItem['rate'] : null,
                'freight_charges' => $freight,
                'other_charges' => $other,
                'invoice_discount' => $invoiceDiscount,
                'payment_status' => $invoice->payment_status,
                'due_amount' => round((float) $invoice->due_amount, 2),
                'is_pending_soda' => $isPendingSoda,
                'explicit_pending_soda' => (bool) $invoice->is_pending_soda,
                'line_items' => $lineItems,
                'created_at_sort' => $invoice->created_at?->format('Y-m-d H:i:s') ?? '',
            ]
        );
    }

    private function buildPaymentRow(Party $party, SalePayment|PurchasePayment $payment, string $kind, string $book): array
    {
        $isReceipt = $kind === 'receipt';
        $isAdvance = ! $payment->sale_id && ! $payment->purchase_id;
        $invoiceNumber = $isReceipt ? ($payment->sale?->invoice_number ?? 'Advance') : ($payment->purchase?->invoice_number ?? 'Advance');
        $invoiceModel = $isReceipt ? $payment->sale : $payment->purchase;

        $accountName = trim((string) ($payment->account?->account_name ?? ''));
        $methodLabel = match ($payment->method) {
            'bank_transfer' => 'Bank Transfer',
            'cheque' => 'Cheque',
            'online' => 'Online',
            'adjustment' => 'Adjustment',
            default => 'Cash',
        };
        $primaryLabel = $accountName !== '' ? $accountName : $methodLabel;

        $notes = trim((string) ($payment->notes ?? ''));
        $ignoreAutoNotes = str_starts_with($notes, 'Payment recorded with ') || str_starts_with($notes, 'Payment adjusted while editing ');
        $ref = trim((string) ($payment->reference ?? ''));

        $detail = $primaryLabel;
        if ($notes !== '' && ! $ignoreAutoNotes) {
            $detail .= ' — '.$notes;
        } elseif ($ref !== '' && stripos($primaryLabel, $ref) === false) {
            $detail .= ' ('.$ref.')';
        }

        $subParts = [$isAdvance
            ? ($isReceipt ? 'Advance customer receipt' : 'Advance supplier payment')
            : (($isReceipt ? 'Payment received for ' : 'Payment made for ').$invoiceNumber)];
        if ($payment->transaction_number) {
            $subParts[] = $payment->transaction_number;
        }
        if ($accountName !== '' && $methodLabel !== $accountName) {
            $subParts[] = $methodLabel;
        }

        $amount = (float) $payment->amount;

        return $this->row(
            $party,
            $book,
            $kind,
            $payment->payment_date?->format('Y-m-d'),
            $payment->payment_date?->format('Y-m-d'),
            ($isReceipt ? 'Payment received for ' : 'Payment made for ').$invoiceNumber,
            $isReceipt ? 0.0 : $amount,
            $isReceipt ? $amount : 0.0,
            $payment->transaction_number ?: $payment->reference,
            $payment->id,
            [
                'invoice_no' => ($invoiceNumber !== 'sale' && $invoiceNumber !== 'purchase') ? $invoiceNumber : ($payment->transaction_number ?: ''),
                'detail' => $detail,
                'sub_detail' => implode(' · ', $subParts),
                'url' => $invoiceModel
                    ? ($isReceipt ? route('sales.show', $invoiceModel) : route('purchases.show', $invoiceModel))
                    : null,
                'created_at_sort' => $payment->created_at?->format('Y-m-d H:i:s') ?? '',
            ]
        );
    }

    /**
     * Expand multi-item invoices into one ledger row per item (plus optional
     * charges/discount rows) so every product displays its exact weight and rate.
     */
    private function expandDetailedRows(Collection $rows): Collection
    {
        $expanded = collect();

        foreach ($rows as $row) {
            $lineItems = $row['line_items'] ?? [];
            $isMultiLine = in_array($row['type'], ['sale', 'purchase'], true) && count($lineItems) > 1;

            if (! $isMultiLine) {
                $expanded->push($row);
                continue;
            }

            $isSale = $row['type'] === 'sale';
            $notes = trim((string) ($row['notes'] ?? ''));
            $kindWord = $isSale ? 'Sale' : 'Purchase';

            foreach ($lineItems as $item) {
                $itemDetail = $item['product_name'].' '.$kindWord.($notes !== '' ? ' — '.$notes : '');
                $sub = $row['description'].($item['discount'] > 0 ? ' · Item disc: '.number_format($item['discount'], 2) : '');

                $expanded->push(array_merge($row, [
                    'detail' => $itemDetail,
                    'sub_detail' => $sub,
                    'weight' => $item['weight'],
                    'unit_name' => $item['unit_name'],
                    'rate' => $item['rate'],
                    'debit' => $isSale ? $item['total'] : 0.0,
                    'credit' => $isSale ? 0.0 : $item['total'],
                ]));
            }

            $charges = round((float) ($row['freight_charges'] ?? 0) + (float) ($row['other_charges'] ?? 0), 2);
            if ($charges > 0) {
                $expanded->push(array_merge($row, [
                    'detail' => 'Freight & Charges ('.$row['reference'].')',
                    'sub_detail' => $row['description'],
                    'weight' => null,
                    'unit_name' => null,
                    'rate' => null,
                    'debit' => $isSale ? $charges : 0.0,
                    'credit' => $isSale ? 0.0 : $charges,
                ]));
            }

            $invoiceDiscount = round((float) ($row['invoice_discount'] ?? 0), 2);
            if ($invoiceDiscount > 0) {
                $expanded->push(array_merge($row, [
                    'detail' => 'Invoice Discount ('.$row['reference'].')',
                    'sub_detail' => $row['description'],
                    'weight' => null,
                    'unit_name' => null,
                    'rate' => null,
                    'debit' => $isSale ? 0.0 : $invoiceDiscount,
                    'credit' => $isSale ? $invoiceDiscount : 0.0,
                ]));
            }
        }

        return $expanded->values();
    }

    private function searchableText(array $row): string
    {
        return trim(implode(' ', array_filter([
            $row['detail'] ?? '',
            $row['sub_detail'] ?? '',
            $row['description'] ?? '',
            $row['truck_no'] ?? '',
            $row['transaction_id'] ?? '',
            $row['reference'] ?? '',
        ])));
    }

    private function row(
        Party $party,
        string $book,
        string $type,
        ?string $dateKey,
        ?string $displayDate,
        string $description,
        float $debit,
        float $credit,
        ?string $reference,
        ?int $id = null,
        array $extra = []
    ): array {
        $formattedShortDate = $displayDate
            ? \Carbon\Carbon::parse($displayDate)->format('d-m-y')
            : ($dateKey && $dateKey !== '0000-00-00' ? \Carbon\Carbon::parse($dateKey)->format('d-m-y') : '');

        return array_merge([
            'party_id' => $party->id,
            'book' => $book,
            'type' => $type,
            'date_key' => $dateKey ?: '0000-00-00',
            'date' => $displayDate ?: ($dateKey && $dateKey !== '0000-00-00' ? $dateKey : '—'),
            'display_date' => $formattedShortDate,
            'transaction_id' => strtoupper(substr($type, 0, 3)).'-'.($id ?? 'OPEN'),
            'description' => $description,
            'detail' => $description,
            'sub_detail' => null,
            'url' => null,
            'truck_no' => null,
            'credit_days' => null,
            'due_date' => null,
            'due_date_short' => null,
            'invoice_no' => null,
            'weight' => null,
            'unit_name' => null,
            'rate' => null,
            'freight_charges' => 0.0,
            'other_charges' => 0.0,
            'invoice_discount' => 0.0,
            'payment_status' => null,
            'due_amount' => 0.0,
            'is_pending_soda' => false,
            'explicit_pending_soda' => false,
            'line_items' => [],
            'debit' => round($debit, 2),
            'credit' => round($credit, 2),
            'reference' => $reference,
            'id' => $id ?? 0,
        ], $extra);
    }
}
