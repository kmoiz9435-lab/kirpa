<?php

namespace App\Services;

use App\Models\Broker;
use App\Models\BrokerCommission;
use App\Models\BrokerLedgerAdjustment;
use App\Models\BrokerPayment;
use App\Models\CashAccount;
use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\Cheque;
use App\Models\JournalLine;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\StockCleaning;
use App\Models\StockMovement;
use App\Models\Todo;
use App\Models\WarehouseStock;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Read-only reporting over the real Sales, Purchases, Stock, Payments, Party
 * Ledger and Accounting data. No duplicate tables are created; every figure is
 * derived from existing records and existing calculations (StockValuationService,
 * StockLedgerService, LedgerService, CashAccountService, weighted-average cost).
 */
class ReportingService
{
    public const PERIODS = ['today', 'yesterday', 'this_week', 'this_month', 'last_month', 'this_year', 'custom'];

    public const PAYMENT_STATUSES = ['paid', 'partial', 'unpaid'];

    public function __construct(
        private readonly StockValuationService $valuation,
        private readonly StockLedgerService $stockLedger,
        private readonly LedgerService $ledger,
        private readonly CashAccountService $accounts,
    ) {
    }

    /* ======================================================================
       Date range
       ====================================================================== */

    /**
     * Resolve + validate a period/preset or explicit from/to custom range.
     *
     * @return array{from: ?string, to: ?string, period: string, label: string}
     */
    public function resolveRange(array $input): array
    {
        $today = Carbon::today();
        $period = (string) ($input['period'] ?? '');
        $from = $input['from'] ?? null;
        $to = $input['to'] ?? null;

        // Explicit dates always win (custom range); validate strictly.
        if ($from !== null && $from !== '' || $to !== null && $to !== '') {
            $from = $this->validateDate($from, 'from');
            $to = $this->validateDate($to, 'to');

            if ($from && $to && $from > $to) {
                throw ValidationException::withMessages(['from' => 'Start date cannot be after end date.']);
            }

            return [
                'from' => $from,
                'to' => $to,
                'period' => 'custom',
                'label' => trim(($from ?? '…').' → '.($to ?? '…')),
            ];
        }

        $period = in_array($period, self::PERIODS, true) ? $period : 'this_month';

        switch ($period) {
            case 'today':
                $from = $to = $today->toDateString();
                $label = 'Today';
                break;
            case 'yesterday':
                $from = $to = $today->copy()->subDay()->toDateString();
                $label = 'Yesterday';
                break;
            case 'this_week':
                $from = $today->copy()->startOfWeek()->toDateString();
                $to = $today->copy()->endOfWeek()->toDateString();
                $label = 'This Week';
                break;
            case 'this_month':
                $from = $today->copy()->startOfMonth()->toDateString();
                $to = $today->copy()->endOfMonth()->toDateString();
                $label = 'This Month';
                break;
            case 'last_month':
                $from = $today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString();
                $to = $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString();
                $label = 'Last Month';
                break;
            case 'this_year':
                $from = $today->copy()->startOfYear()->toDateString();
                $to = $today->copy()->endOfYear()->toDateString();
                $label = 'This Year';
                break;
            default: // custom with no dates -> unbounded
                $from = $to = null;
                $label = 'Custom Range';
        }

        return ['from' => $from, 'to' => $to, 'period' => $period, 'label' => $label];
    }

    private function validateDate(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            throw ValidationException::withMessages([$field => 'Invalid date.']);
        }

        $value = trim($value);

        try {
            $date = Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable $e) {
            $date = false;
        }

        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([$field => 'Date must be a valid YYYY-MM-DD value.']);
        }

        return $value;
    }

    /* ======================================================================
       Reports Dashboard
       ====================================================================== */

    public function dashboard(string $from, string $to): array
    {
        $sales = $this->salesTotals($from, $to);
        $purchases = $this->purchasesTotals($from, $to);
        $stock = $this->stockSnapshot($to);
        $cash = $this->cashPosition($to);
        $party = $this->partyOutstanding();
        $pnl = $this->profitAndLoss($from, $to);

        return [
            'total_sales' => $sales['grand_total'],
            'total_purchases' => $purchases['grand_total'],
            'total_profit' => $pnl['net_profit'],
            // Total Profit only when reliable cost data exists (existing weighted-average cost); P&L flags incompleteness separately.
            'profit_reliable' => $pnl['cost_reliable'],
            'profit_incomplete_reasons' => $pnl['incomplete_reasons'],
            'total_receivables' => $party['total_receivables'],
            'total_payables' => $party['total_payables'],
            'cash_balance' => $cash['cash'],
            'bank_balance' => $cash['bank'],
            'total_stock_value' => $stock['value'],
            'low_stock' => $stock['low'],
            'out_of_stock' => $stock['out'],
            'total_products' => $stock['products'],
            'sales_orders' => $sales['count'],
            'purchase_orders' => $purchases['count'],
            'broker_commissions' => $pnl['broker_commissions'] ?? 0.0,
            'broker_payables' => app(BrokerLedgerService::class)->totalOutstandingPayable(),
            'sales_returns_available' => $this->returnsAvailable('sale'),
            'purchase_returns_available' => $this->returnsAvailable('purchase'),
        ];
    }

    /* ======================================================================
       Sales
       ====================================================================== */

    private function salesQuery(array $f): Builder
    {
        return Sale::query()
            ->where('status', Sale::STATUS_CONFIRMED)
            ->betweenDates($f['from'] ?? null, $f['to'] ?? null)
            ->when(($f['search'] ?? '') !== '', fn (Builder $q) => $q->search($f['search']))
            ->when(! empty($f['party_id']), fn (Builder $q) => $q->where('party_id', (int) $f['party_id']))
            ->when(! empty($f['payment_status']) && in_array($f['payment_status'], self::PAYMENT_STATUSES, true),
                fn (Builder $q) => $q->ofPaymentStatus($f['payment_status']));
    }

    public function salesTotals(string $from, string $to): array
    {
        $row = Sale::query()->where('status', Sale::STATUS_CONFIRMED)->betweenDates($from, $to)
            ->selectRaw('COUNT(*) AS count,
                         COALESCE(SUM(subtotal),0) AS subtotal,
                         COALESCE(SUM(discount_amount),0) AS discount,
                         COALESCE(SUM(grand_total),0) AS grand_total,
                         COALESCE(SUM(paid_amount),0) AS paid,
                         COALESCE(SUM(due_amount),0) AS due')
            ->first();

        return [
            'count' => (int) ($row->count ?? 0),
            'subtotal' => round((float) ($row->subtotal ?? 0), 2),
            'discount' => round((float) ($row->discount ?? 0), 2),
            'grand_total' => round((float) ($row->grand_total ?? 0), 2),
            'paid' => round((float) ($row->paid ?? 0), 2),
            'due' => round((float) ($row->due ?? 0), 2),
        ];
    }

    /** Daily sales (grouped by date). */
    public function salesDaily(array $f): array
    {
        $rows = $this->salesQuery($f)->orderBy('sale_date')->get(['sale_date', 'subtotal', 'discount_amount', 'grand_total', 'paid_amount', 'due_amount']);

        $grouped = $this->groupAggregate($rows, fn (Sale $s) => $s->sale_date?->format('Y-m-d'), 'count', [
            'subtotal' => fn (Sale $s) => (float) $s->subtotal,
            'discount' => fn (Sale $s) => (float) $s->discount_amount,
            'grand_total' => fn (Sale $s) => (float) $s->grand_total,
            'paid' => fn (Sale $s) => (float) $s->paid_amount,
            'due' => fn (Sale $s) => (float) $s->due_amount,
        ], 'key');

        return $this->finalizeGrouped($grouped, ['key' => 'Date', 'count' => 'Invoices', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total', 'paid' => 'Paid', 'due' => 'Due']);
    }

    /** Monthly sales (grouped by year-month). */
    public function salesMonthly(array $f): array
    {
        $rows = $this->salesQuery($f)->orderBy('sale_date')->get(['sale_date', 'subtotal', 'discount_amount', 'grand_total', 'paid_amount', 'due_amount']);

        $grouped = $this->groupAggregate($rows, fn (Sale $s) => $s->sale_date?->format('Y-m'), 'count', [
            'subtotal' => fn (Sale $s) => (float) $s->subtotal,
            'discount' => fn (Sale $s) => (float) $s->discount_amount,
            'grand_total' => fn (Sale $s) => (float) $s->grand_total,
            'paid' => fn (Sale $s) => (float) $s->paid_amount,
            'due' => fn (Sale $s) => (float) $s->due_amount,
        ], 'key');

        return $this->finalizeGrouped($grouped, ['key' => 'Month', 'count' => 'Invoices', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total', 'paid' => 'Paid', 'due' => 'Due']);
    }

    /** Date-wise sales: each invoice ordered by date. */
    public function salesDateWise(array $f, int $page, int $perPage): array
    {
        $query = $this->salesQuery($f)->with('party')->withSum('items as quantity', 'quantity')
            ->orderBy('sale_date')->orderBy('id');

        return $this->paginate($query, $page, $perPage, fn (Sale $s) => [
            'date' => $s->sale_date?->format('Y-m-d'),
            'invoice_number' => $s->invoice_number,
            'party' => $s->party?->party_name ?? '—',
            'quantity' => round((float) ($s->quantity ?? 0), 3),
            'subtotal' => round((float) $s->subtotal, 2),
            'discount' => round((float) $s->discount_amount, 2),
            'grand_total' => round((float) $s->grand_total, 2),
            'paid' => round((float) $s->paid_amount, 2),
            'due' => round((float) $s->due_amount, 2),
            'payment_status' => $s->payment_status,
        ], $f, ['date' => 'Date', 'invoice_number' => 'Invoice', 'party' => 'Customer', 'quantity' => 'Qty', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total', 'paid' => 'Paid', 'due' => 'Due', 'payment_status' => 'Status']);
    }

    /** Sales Invoice report. */
    public function salesInvoiceReport(array $f, int $page, int $perPage): array
    {
        $query = $this->salesQuery($f)->with('party')->withSum('items as quantity', 'quantity')
            ->orderByDesc('sale_date')->orderByDesc('id');

        return $this->paginate($query, $page, $perPage, fn (Sale $s) => [
            'invoice_number' => $s->invoice_number,
            'date' => $s->sale_date?->format('Y-m-d'),
            'party' => $s->party?->party_name ?? '—',
            'quantity' => round((float) ($s->quantity ?? 0), 3),
            'subtotal' => round((float) $s->subtotal, 2),
            'discount' => round((float) $s->discount_amount, 2),
            'grand_total' => round((float) $s->grand_total, 2),
            'paid' => round((float) $s->paid_amount, 2),
            'due' => round((float) $s->due_amount, 2),
            'payment_status' => $s->payment_status,
        ], $f, ['invoice_number' => 'Invoice', 'date' => 'Date', 'party' => 'Customer', 'quantity' => 'Qty', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total', 'paid' => 'Paid', 'due' => 'Due', 'payment_status' => 'Status']);
    }

    /** Product-wise sales. */
    public function salesProductWise(array $f): array
    {
        return $this->salesByDimension($f, 'product', ['name' => 'Product', 'sku' => 'SKU', 'category' => 'Category']);
    }

    /** Category-wise sales. */
    public function salesCategoryWise(array $f): array
    {
        return $this->salesByDimension($f, 'category', ['name' => 'Category']);
    }

    /** Customer-wise sales. */
    public function salesCustomerWise(array $f): array
    {
        return $this->salesByDimension($f, 'customer', ['name' => 'Customer', 'party_code' => 'Code']);
    }

    private function salesByDimension(array $f, string $dimension, array $nameColumns): array
    {
        $query = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('parties', 'parties.id', '=', 'sales.party_id')
            ->where('sales.status', Sale::STATUS_CONFIRMED);

        if (! empty($f['from'])) $query->whereDate('sales.sale_date', '>=', $f['from']);
        if (! empty($f['to'])) $query->whereDate('sales.sale_date', '<=', $f['to']);
        if (! empty($f['party_id'])) $query->where('sales.party_id', (int) $f['party_id']);
        if (! empty($f['product_id'])) $query->where('sale_items.product_id', (int) $f['product_id']);
        if (! empty($f['category_id'])) $query->where('products.category_id', (int) $f['category_id']);
        if (! empty($f['search'])) {
            $s = '%'.$f['search'].'%';
            $query->where(function ($w) use ($s) {
                $w->where('products.product_name', 'like', $s)->orWhere('products.sku', 'like', $s)
                    ->orWhere('parties.party_name', 'like', $s)->orWhere('sales.invoice_number', 'like', $s);
            });
        }

        $nameCols = match ($dimension) {
            'category' => ['categories.category_name as name'],
            'customer' => ['parties.party_name as name', 'parties.party_code as party_code'],
            default => ['products.id as product_id', 'products.product_name as name', 'products.sku as sku', 'categories.category_name as category'],
        };

        $lotSalesByProduct = collect();
        if ($dimension === 'product') {
            $lotSalesByProduct = (clone $query)
                ->leftJoin('product_lots', 'product_lots.id', '=', 'sale_items.lot_id')
                ->selectRaw("
                    sale_items.product_id,
                    COALESCE(product_lots.lot_number, 'Without Lot') AS lot_number,
                    COALESCE(SUM(COALESCE(sale_items.base_quantity, sale_items.quantity)),0) AS qty,
                    COALESCE(SUM(sale_items.total + sale_items.discount),0) AS gross,
                    COALESCE(SUM(sale_items.discount),0) AS discount,
                    COALESCE(SUM(sale_items.total),0) AS grand_total
                ")
                ->groupBy('sale_items.product_id', DB::raw("COALESCE(product_lots.lot_number, 'Without Lot')"))
                ->get()
                ->groupBy('product_id');
        }

        $group = match ($dimension) {
            'category' => ['categories.id', 'categories.category_name'],
            'customer' => ['parties.id', 'parties.party_name', 'parties.party_code'],
            default => ['products.id', 'products.product_name', 'products.sku', 'categories.category_name'],
        };

        $rows = $query->selectRaw('
                COALESCE(SUM(COALESCE(sale_items.base_quantity, sale_items.quantity)),0) AS quantity,
                COALESCE(SUM(sale_items.total + sale_items.discount),0) AS gross,
                COALESCE(SUM(sale_items.discount),0) AS discount,
                COALESCE(SUM(sale_items.total),0) AS grand_total')
            ->addSelect($nameCols)
            ->groupBy($group)
            ->orderByRaw('grand_total DESC')
            ->get();

        $mapped = $rows->map(function ($r) use ($dimension, $lotSalesByProduct) {
            $out = [];
            foreach ((array) $r as $k => $v) $out[$k] = $v;
            $out['name'] = $r->name ?? null;
            $out['quantity'] = round((float) $r->quantity, 3);
            $out['gross'] = round((float) $r->gross, 2);
            $out['discount'] = round((float) $r->discount, 2);
            $out['grand_total'] = round((float) $r->grand_total, 2);
            $out['subtotal'] = $out['gross'];
            if ($dimension === 'product') {
                $pid = $r->product_id ?? null;
                $prodLots = ($pid && isset($lotSalesByProduct[$pid])) ? $lotSalesByProduct[$pid] : collect();
                $hasRealLots = $prodLots->contains(fn ($l) => $l->lot_number !== 'Without Lot');
                $out['lots'] = $hasRealLots
                    ? $prodLots->map(fn ($l) => [
                        'lot_number' => $l->lot_number,
                        'qty' => round((float) $l->qty, 3),
                        'subtotal' => round((float) $l->gross, 2),
                        'discount' => round((float) $l->discount, 2),
                        'grand_total' => round((float) $l->grand_total, 2),
                    ])->values()->all()
                    : [];
            }
            return $out;
        });

        $columns = ['name' => $nameColumns];
        // build column map
        $colMap = ['name' => array_values($nameColumns)[0] ?? 'Name'];
        // simpler: explicit
        $colMap = match ($dimension) {
            'category' => ['name' => 'Category', 'quantity' => 'Qty', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total'],
            'customer' => ['name' => 'Customer', 'party_code' => 'Code', 'quantity' => 'Qty', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total'],
            default => ['name' => 'Product', 'sku' => 'SKU', 'category' => 'Category', 'quantity' => 'Qty', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total', 'lots' => 'Lots'],
        };

        return $this->finalizeCollection($mapped, $colMap);
    }

    /** Payment status report for sales. */
    public function salesPaymentStatus(array $f, int $page, int $perPage): array
    {
        // status filter is applied via payment_status in salesQuery; here list all
        $query = $this->salesQuery($f)->with('party')->withSum('items as quantity', 'quantity')
            ->orderByDesc('sale_date')->orderByDesc('id');

        return $this->paginate($query, $page, $perPage, fn (Sale $s) => [
            'invoice_number' => $s->invoice_number,
            'date' => $s->sale_date?->format('Y-m-d'),
            'party' => $s->party?->party_name ?? '—',
            'grand_total' => round((float) $s->grand_total, 2),
            'paid' => round((float) $s->paid_amount, 2),
            'due' => round((float) $s->due_amount, 2),
            'payment_status' => $s->payment_status,
        ], $f, ['invoice_number' => 'Invoice', 'date' => 'Date', 'party' => 'Customer', 'grand_total' => 'Grand Total', 'paid' => 'Paid', 'due' => 'Due', 'payment_status' => 'Status']);
    }

    /* ======================================================================
       Purchases
       ====================================================================== */

    private function purchasesQuery(array $f): Builder
    {
        return Purchase::query()
            ->where('status', Purchase::STATUS_CONFIRMED)
            ->betweenDates($f['from'] ?? null, $f['to'] ?? null)
            ->when(($f['search'] ?? '') !== '', fn (Builder $q) => $q->search($f['search']))
            ->when(! empty($f['party_id']), fn (Builder $q) => $q->where('party_id', (int) $f['party_id']))
            ->when(! empty($f['payment_status']) && in_array($f['payment_status'], self::PAYMENT_STATUSES, true),
                fn (Builder $q) => $q->ofPaymentStatus($f['payment_status']));
    }

    public function purchasesTotals(string $from, string $to): array
    {
        $row = Purchase::query()->where('status', Purchase::STATUS_CONFIRMED)->betweenDates($from, $to)
            ->selectRaw('COUNT(*) AS count,
                         COALESCE(SUM(subtotal),0) AS subtotal,
                         COALESCE(SUM(discount_amount),0) AS discount,
                         COALESCE(SUM(grand_total),0) AS grand_total,
                         COALESCE(SUM(paid_amount),0) AS paid,
                         COALESCE(SUM(due_amount),0) AS due')
            ->first();

        return [
            'count' => (int) ($row->count ?? 0),
            'subtotal' => round((float) ($row->subtotal ?? 0), 2),
            'discount' => round((float) ($row->discount ?? 0), 2),
            'grand_total' => round((float) ($row->grand_total ?? 0), 2),
            'paid' => round((float) ($row->paid ?? 0), 2),
            'due' => round((float) ($row->due ?? 0), 2),
        ];
    }

    public function purchasesDaily(array $f): array
    {
        $rows = $this->purchasesQuery($f)->orderBy('purchase_date')->get(['purchase_date', 'subtotal', 'discount_amount', 'grand_total', 'paid_amount', 'due_amount']);

        $grouped = $this->groupAggregate($rows, fn (Purchase $p) => $p->purchase_date?->format('Y-m-d'), 'count', [
            'subtotal' => fn (Purchase $p) => (float) $p->subtotal,
            'discount' => fn (Purchase $p) => (float) $p->discount_amount,
            'grand_total' => fn (Purchase $p) => (float) $p->grand_total,
            'paid' => fn (Purchase $p) => (float) $p->paid_amount,
            'due' => fn (Purchase $p) => (float) $p->due_amount,
        ], 'key');

        return $this->finalizeGrouped($grouped, ['key' => 'Date', 'count' => 'Bills', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total', 'paid' => 'Paid', 'due' => 'Due']);
    }

    public function purchasesMonthly(array $f): array
    {
        $rows = $this->purchasesQuery($f)->orderBy('purchase_date')->get(['purchase_date', 'subtotal', 'discount_amount', 'grand_total', 'paid_amount', 'due_amount']);

        $grouped = $this->groupAggregate($rows, fn (Purchase $p) => $p->purchase_date?->format('Y-m'), 'count', [
            'subtotal' => fn (Purchase $p) => (float) $p->subtotal,
            'discount' => fn (Purchase $p) => (float) $p->discount_amount,
            'grand_total' => fn (Purchase $p) => (float) $p->grand_total,
            'paid' => fn (Purchase $p) => (float) $p->paid_amount,
            'due' => fn (Purchase $p) => (float) $p->due_amount,
        ], 'key');

        return $this->finalizeGrouped($grouped, ['key' => 'Month', 'count' => 'Bills', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total', 'paid' => 'Paid', 'due' => 'Due']);
    }

    public function purchasesDateWise(array $f, int $page, int $perPage): array
    {
        $query = $this->purchasesQuery($f)->with('party')->withSum('items as quantity', 'quantity')
            ->orderBy('purchase_date')->orderBy('id');

        return $this->paginate($query, $page, $perPage, fn (Purchase $p) => [
            'date' => $p->purchase_date?->format('Y-m-d'),
            'invoice_number' => $p->invoice_number,
            'party' => $p->party?->party_name ?? '—',
            'quantity' => round((float) ($p->quantity ?? 0), 3),
            'subtotal' => round((float) $p->subtotal, 2),
            'discount' => round((float) $p->discount_amount, 2),
            'grand_total' => round((float) $p->grand_total, 2),
            'paid' => round((float) $p->paid_amount, 2),
            'due' => round((float) $p->due_amount, 2),
            'payment_status' => $p->payment_status,
        ], $f, ['date' => 'Date', 'invoice_number' => 'Bill', 'party' => 'Supplier', 'quantity' => 'Qty', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total', 'paid' => 'Paid', 'due' => 'Due', 'payment_status' => 'Status']);
    }

    public function purchaseInvoiceReport(array $f, int $page, int $perPage): array
    {
        $query = $this->purchasesQuery($f)->with('party')->withSum('items as quantity', 'quantity')
            ->orderByDesc('purchase_date')->orderByDesc('id');

        return $this->paginate($query, $page, $perPage, fn (Purchase $p) => [
            'invoice_number' => $p->invoice_number,
            'date' => $p->purchase_date?->format('Y-m-d'),
            'party' => $p->party?->party_name ?? '—',
            'quantity' => round((float) ($p->quantity ?? 0), 3),
            'subtotal' => round((float) $p->subtotal, 2),
            'discount' => round((float) $p->discount_amount, 2),
            'grand_total' => round((float) $p->grand_total, 2),
            'paid' => round((float) $p->paid_amount, 2),
            'due' => round((float) $p->due_amount, 2),
            'payment_status' => $p->payment_status,
        ], $f, ['invoice_number' => 'Bill', 'date' => 'Date', 'party' => 'Supplier', 'quantity' => 'Qty', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total', 'paid' => 'Paid', 'due' => 'Due', 'payment_status' => 'Status']);
    }

    public function purchasesProductWise(array $f): array
    {
        return $this->purchasesByDimension($f, 'product');
    }

    public function purchasesCategoryWise(array $f): array
    {
        return $this->purchasesByDimension($f, 'category');
    }

    public function purchasesSupplierWise(array $f): array
    {
        return $this->purchasesByDimension($f, 'supplier');
    }

    private function purchasesByDimension(array $f, string $dimension): array
    {
        $query = DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('products', 'products.id', '=', 'purchase_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('parties', 'parties.id', '=', 'purchases.party_id')
            ->where('purchases.status', Purchase::STATUS_CONFIRMED);

        if (! empty($f['from'])) $query->whereDate('purchases.purchase_date', '>=', $f['from']);
        if (! empty($f['to'])) $query->whereDate('purchases.purchase_date', '<=', $f['to']);
        if (! empty($f['party_id'])) $query->where('purchases.party_id', (int) $f['party_id']);
        if (! empty($f['product_id'])) $query->where('purchase_items.product_id', (int) $f['product_id']);
        if (! empty($f['category_id'])) $query->where('products.category_id', (int) $f['category_id']);
        if (! empty($f['search'])) {
            $s = '%'.$f['search'].'%';
            $query->where(function ($w) use ($s) {
                $w->where('products.product_name', 'like', $s)->orWhere('products.sku', 'like', $s)
                    ->orWhere('parties.party_name', 'like', $s)->orWhere('purchases.invoice_number', 'like', $s);
            });
        }

        $nameCols = match ($dimension) {
            'category' => ['categories.category_name as name'],
            'supplier' => ['parties.party_name as name', 'parties.party_code as party_code'],
            default => ['products.product_name as name', 'products.sku as sku', 'categories.category_name as category'],
        };

        $group = match ($dimension) {
            'category' => ['categories.id', 'categories.category_name'],
            'supplier' => ['parties.id', 'parties.party_name', 'parties.party_code'],
            default => ['products.id', 'products.product_name', 'products.sku', 'categories.category_name'],
        };

        $rows = $query->selectRaw('
                COALESCE(SUM(purchase_items.quantity),0) AS quantity,
                COALESCE(SUM(purchase_items.total + purchase_items.discount),0) AS gross,
                COALESCE(SUM(purchase_items.discount),0) AS discount,
                COALESCE(SUM(purchase_items.total),0) AS grand_total')
            ->addSelect($nameCols)
            ->groupBy($group)
            ->orderByRaw('grand_total DESC')
            ->get();

        $mapped = $rows->map(function ($r) {
            $out = (array) $r;
            $out['name'] = $r->name ?? null;
            $out['quantity'] = round((float) $r->quantity, 3);
            $out['gross'] = round((float) $r->gross, 2);
            $out['discount'] = round((float) $r->discount, 2);
            $out['grand_total'] = round((float) $r->grand_total, 2);
            $out['subtotal'] = $out['gross'];
            return $out;
        });

        $colMap = match ($dimension) {
            'category' => ['name' => 'Category', 'quantity' => 'Qty', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total'],
            'supplier' => ['name' => 'Supplier', 'party_code' => 'Code', 'quantity' => 'Qty', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total'],
            default => ['name' => 'Product', 'sku' => 'SKU', 'category' => 'Category', 'quantity' => 'Qty', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'grand_total' => 'Grand Total'],
        };

        return $this->finalizeCollection($mapped, $colMap);
    }

    public function purchasesPaymentStatus(array $f, int $page, int $perPage): array
    {
        $query = $this->purchasesQuery($f)->with('party')->withSum('items as quantity', 'quantity')
            ->orderByDesc('purchase_date')->orderByDesc('id');

        return $this->paginate($query, $page, $perPage, fn (Purchase $p) => [
            'invoice_number' => $p->invoice_number,
            'date' => $p->purchase_date?->format('Y-m-d'),
            'party' => $p->party?->party_name ?? '—',
            'grand_total' => round((float) $p->grand_total, 2),
            'paid' => round((float) $p->paid_amount, 2),
            'due' => round((float) $p->due_amount, 2),
            'payment_status' => $p->payment_status,
        ], $f, ['invoice_number' => 'Bill', 'date' => 'Date', 'party' => 'Supplier', 'grand_total' => 'Grand Total', 'paid' => 'Paid', 'due' => 'Due', 'payment_status' => 'Status']);
    }

    /* ======================================================================
       Stock & Inventory
       ====================================================================== */

    /** Current stock snapshot, optionally reconstructed as of `to`. */
    public function stockSnapshot(?string $to): array
    {
        $products = Product::query()->with(['stock', 'category', 'unit'])->get();

        $value = 0.0;
        $low = 0;
        $out = 0;
        $units = 0.0;

        foreach ($products as $product) {
            $qty = $this->stockQuantityAsOf($product, $to);
            $value += $this->valuation->stockValue($product, $qty);
            $units += $qty;
            if ($qty <= 0) $out++;
            elseif ($qty <= (float) $product->minimum_stock) $low++;
        }

        return [
            'products' => $products->count(),
            'units' => round($units, 3),
            'value' => round($value, 2),
            'low' => $low,
            'out' => $out,
        ];
    }

    /** Current stock report rows. */
    public function stockCurrent(array $f, int $page, int $perPage): array
    {
        return $this->stockRows($f, $page, $perPage, 'all');
    }

    public function stockLow(array $f, int $page, int $perPage): array
    {
        return $this->stockRows($f, $page, $perPage, 'low');
    }

    public function outOfStock(array $f, int $page, int $perPage): array
    {
        return $this->stockRows($f, $page, $perPage, 'out');
    }

    private function stockRows(array $f, int $page, int $perPage, string $filter): array
    {
        $products = Product::query()->with(['stock', 'category', 'unit'])
            ->when(($f['search'] ?? '') !== '', fn (Builder $q) => $q->search($f['search']))
            ->when(! empty($f['category_id']), fn (Builder $q) => $q->ofCategory((int) $f['category_id']))
            ->orderBy('product_name')->get();

        $to = $f['to'] ?? null;

        $rows = $products->map(function (Product $product) use ($to) {
            $qty = $this->stockQuantityAsOf($product, $to);
            $status = $qty <= 0 ? 'out' : ($qty <= (float) $product->minimum_stock ? 'low' : 'in');

            return [
                'product' => $product->product_name,
                'sku' => $product->sku,
                'category' => $product->category?->category_name ?? '—',
                'unit' => $product->unit?->short_name ?? $product->unit?->unit_name ?? '—',
                'quantity' => round($qty, 3),
                'minimum_stock' => round((float) $product->minimum_stock, 3),
                'average_cost' => $this->valuation->averageCost($product),
                'value' => $this->valuation->stockValue($product, $qty),
                'status' => $status,
            ];
        });

        if ($filter === 'low') $rows = $rows->filter(fn ($r) => $r['status'] === 'low')->values();
        if ($filter === 'out') $rows = $rows->filter(fn ($r) => $r['status'] === 'out')->values();

        $summary = [
            'total_value' => round($rows->sum('value'), 2),
            'total_quantity' => round($rows->sum('quantity'), 3),
            'count' => $rows->count(),
        ];

        $columns = ['product' => 'Product', 'sku' => 'SKU', 'category' => 'Category', 'unit' => 'Unit', 'quantity' => 'On Hand', 'minimum_stock' => 'Min Stock', 'average_cost' => 'Avg Cost', 'value' => 'Stock Value', 'status' => 'Status'];

        return $this->paginateCollection($rows, $page, $perPage, $columns, $summary);
    }

    /** Stock valuation report (existing weighted-average method; never sale price). */
    public function stockValuation(array $f, int $page, int $perPage): array
    {
        return $this->stockRows($f, $page, $perPage, 'all') + ['valuation_method' => 'weighted_average'];
    }

    public function stockCategoryWise(array $f): array
    {
        $products = Product::query()->with(['stock', 'category'])->get();

        $grouped = $products->groupBy(fn (Product $p) => $p->category?->category_name ?? 'Uncategorized');

        $rows = $grouped->map(function (Collection $items, string $category) {
            $quantity = 0.0; $value = 0.0; $count = 0;
            foreach ($items as $product) {
                $qty = (float) ($product->stock?->quantity ?? 0);
                $quantity += $qty;
                $value += $this->valuation->stockValue($product, $qty);
                $count++;
            }
            return ['name' => $category, 'products' => $count, 'quantity' => round($quantity, 3), 'value' => round($value, 2)];
        })->sortByDesc('value')->values();

        return $this->finalizeCollection($rows, ['name' => 'Category', 'products' => 'Products', 'quantity' => 'Qty', 'value' => 'Stock Value']);
    }

    /** Stock In report. */
    public function stockIn(array $f, int $page, int $perPage): array
    {
        return $this->stockMovements($f, $page, $perPage, 'in');
    }

    /** Stock Out report. */
    public function stockOut(array $f, int $page, int $perPage): array
    {
        return $this->stockMovements($f, $page, $perPage, 'out');
    }

    /** Product movement history. */
    public function productMovements(array $f, int $page, int $perPage): array
    {
        return $this->stockMovements($f, $page, $perPage, null);
    }

    private function stockMovements(array $f, int $page, int $perPage, ?string $direction): array
    {
        $labels = $this->stockLedger->labels();

        $query = StockMovement::query()->with(['product', 'user'])
            ->when(! empty($f['product_id']), fn (Builder $q) => $q->where('product_id', (int) $f['product_id']))
            ->when(! empty($f['from']), fn (Builder $q) => $q->whereDate('occurred_at', '>=', $f['from']))
            ->when(! empty($f['to']), fn (Builder $q) => $q->whereDate('occurred_at', '<=', $f['to']))
            ->when(! empty($f['search']), function (Builder $q) use ($f) {
                $s = '%'.$f['search'].'%';
                $q->where(function ($w) use ($s) {
                    $w->where('note', 'like', $s)->orWhere('reference_type', 'like', $s)
                        ->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', $s)->orWhere('sku', 'like', $s));
                });
            });

        if ($direction === 'in') $query->where('quantity', '>', 0);
        if ($direction === 'out') $query->where('quantity', '<', 0);

        $query->orderByDesc('occurred_at')->orderByDesc('id');

        $summary = [
            'in_quantity' => round((float) (clone $query)->where('quantity', '>', 0)->sum('quantity'), 3),
            'out_quantity' => round(abs((float) (clone $query)->where('quantity', '<', 0)->sum('quantity')), 3),
        ];

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);
        $rows = collect($paginator->items())->map(function (StockMovement $m) use ($labels) {
            $key = $m->type;
            if ($m->reference_type === 'purchase_reversal') $key = 'purchase_reversal';
            elseif ($m->reference_type === 'sale_reversal') $key = 'sale_reversal';
            elseif ($m->reference_type === 'purchase_return_reversal') $key = 'purchase_return_reversal';
            elseif ($m->reference_type === 'sale_return_reversal') $key = 'sale_return_reversal';
            elseif ($m->type === StockMovement::TYPE_ADJUSTMENT) $key = (float) $m->quantity >= 0 ? 'adjustment_increase' : 'adjustment_decrease';

            return [
                'date' => $m->occurred_at?->format('Y-m-d H:i'),
                'product' => $m->product?->product_name ?? '—',
                'sku' => $m->product?->sku ?? '—',
                'type' => $labels[$key] ?? ucfirst(str_replace('_', ' ', (string) $m->type)),
                'direction' => (float) $m->quantity > 0 ? 'In' : 'Out',
                'quantity' => round(abs((float) $m->quantity), 3),
                'balance_after' => round((float) $m->balance_after, 3),
                'reference' => trim(($m->reference_type ?? '').' '.($m->reference_id ?? '')) ?: '—',
                'note' => $m->note ?? '',
            ];
        });

        return $this->wrapPaginator($paginator, $rows, ['date' => 'Date', 'product' => 'Product', 'sku' => 'SKU', 'type' => 'Type', 'direction' => 'Direction', 'quantity' => 'Qty', 'balance_after' => 'Balance', 'reference' => 'Reference', 'note' => 'Note'], $summary);
    }

    /**
     * On-hand quantity. Uses the authoritative current `product_stocks` balance
     * (kept in sync with stock_movements by StockService), matching the existing
     * Stock module. No stock value is ever based on sale price.
     */
    private function stockQuantityAsOf(Product $product, ?string $to): float
    {
        return (float) ($product->stock?->quantity ?? 0);
    }

    /* ======================================================================
       Party / Ledger
       ====================================================================== */

    public function partyOutstanding(): array
    {
        // Single grouped queries (no N+1), matching LedgerService formulas.
        $openingReceivable = (float) Party::query()->sum('opening_receivable');
        $openingPayable = (float) Party::query()->sum('opening_payable');

        $saleDue = (float) Sale::query()->where('status', Sale::STATUS_CONFIRMED)->sum('due_amount');
        $purchaseDue = (float) Purchase::query()->where('status', Purchase::STATUS_CONFIRMED)->sum('due_amount');
        $advanceReceived = Schema::hasTable('sale_payments')
            ? (float) SalePayment::query()->whereNull('sale_id')->sum('amount')
            : 0.0;
        $advancePaid = Schema::hasTable('purchase_payments')
            ? (float) PurchasePayment::query()->whereNull('purchase_id')->sum('amount')
            : 0.0;

        // ledger adjustments
        $adjustments = DB::table('ledger_adjustments')
            ->selectRaw('book, SUM(CASE WHEN direction = \'increase\' THEN amount ELSE -amount END) AS delta')
            ->groupBy('book')->pluck('delta', 'book');

        $receivable = round($openingReceivable + $saleDue + (float) ($adjustments['receivable'] ?? 0) - $advanceReceived, 2);
        $payable = round($openingPayable + $purchaseDue + (float) ($adjustments['payable'] ?? 0) - $advancePaid, 2);

        return [
            'total_receivables' => $receivable,
            'total_payables' => $payable,
            'net' => round($receivable - $payable, 2),
        ];
    }

    /** Party Outstanding report (per party, no N+1). */
    public function partyOutstandingReport(array $f, int $page = 1, int $perPage = 15): array
    {
        $parties = Party::query()
            ->when(! empty($f['party_id']), fn (Builder $q) => $q->where('id', (int) $f['party_id']))
            ->when(($f['search'] ?? '') !== '', fn (Builder $q) => $q->search($f['search']))
            ->when(! empty($f['party_type']), fn (Builder $q) => $q->ofType($f['party_type']))
            ->orderBy('party_name')->get();

        $salesDue = Sale::query()->where('status', Sale::STATUS_CONFIRMED)
            ->selectRaw('party_id, COALESCE(SUM(due_amount),0) due')->groupBy('party_id')->pluck('due', 'party_id');
        $purchaseDue = Purchase::query()->where('status', Purchase::STATUS_CONFIRMED)
            ->selectRaw('party_id, COALESCE(SUM(due_amount),0) due')->groupBy('party_id')->pluck('due', 'party_id');
        $advanceReceivedByParty = Schema::hasTable('sale_payments')
            ? SalePayment::query()->whereNull('sale_id')
                ->selectRaw('party_id, COALESCE(SUM(amount),0) received')->groupBy('party_id')->pluck('received', 'party_id')
            : collect();
        $advancePaidByParty = Schema::hasTable('purchase_payments')
            ? PurchasePayment::query()->whereNull('purchase_id')
                ->selectRaw('party_id, COALESCE(SUM(amount),0) paid')->groupBy('party_id')->pluck('paid', 'party_id')
            : collect();
        $adj = DB::table('ledger_adjustments')
            ->selectRaw('party_id, book, SUM(CASE WHEN direction = \'increase\' THEN amount ELSE -amount END) delta')
            ->groupBy('party_id', 'book')->get()->groupBy('party_id');

        $rows = $parties->map(function (Party $p) use ($salesDue, $purchaseDue, $advanceReceivedByParty, $advancePaidByParty, $adj) {
            $partyAdj = $adj[$p->id] ?? collect();
            $adjRec = (float) (optional($partyAdj->firstWhere('book', 'receivable'))->delta ?? 0);
            $adjPay = (float) (optional($partyAdj->firstWhere('book', 'payable'))->delta ?? 0);
            $advanceReceived = (float) ($advanceReceivedByParty[$p->id] ?? 0);
            $advancePaid = (float) ($advancePaidByParty[$p->id] ?? 0);
            $receivable = round((float) $p->opening_receivable + (float) ($salesDue[$p->id] ?? 0) + $adjRec - $advanceReceived, 2);
            $payable = round((float) $p->opening_payable + (float) ($purchaseDue[$p->id] ?? 0) + $adjPay - $advancePaid, 2);

            return [
                'party_code' => $p->party_code,
                'name' => $p->party_name,
                'party_type' => $p->party_type,
                'opening_receivable' => round((float) $p->opening_receivable, 2),
                'opening_payable' => round((float) $p->opening_payable, 2),
                'receivable' => $receivable,
                'payable' => $payable,
                'net' => round($receivable - $payable, 2),
            ];
        });

        $balanceType = $f['balance_type'] ?? request('balance_type');
        if ($balanceType === 'receivable') {
            $rows = $rows->filter(fn ($r) => $r['net'] > 0)->values();
        } elseif ($balanceType === 'payable') {
            $rows = $rows->filter(fn ($r) => $r['net'] < 0)->values();
        }

        $summary = ['receivable' => round($rows->sum('receivable'), 2), 'payable' => round($rows->sum('payable'), 2)];
        $columns = ['party_code' => 'Code', 'name' => 'Party', 'party_type' => 'Type', 'opening_receivable' => 'Opening Debit (Dr)', 'opening_payable' => 'Opening Credit (Cr)', 'receivable' => 'Debit (Dr)', 'payable' => 'Credit (Cr)', 'net' => 'Net'];

        return $this->paginateCollection($rows, $page, $perPage, $columns, $summary);
    }

    public function customerReceivables(array $f, int $page, int $perPage): array
    {
        $base = $this->partyOutstandingReport(array_merge($f, ['party_type' => null]), 1, PHP_INT_MAX);
        $rows = collect($base['rows'])->filter(fn ($r) => $r['receivable'] > 0 && in_array($r['party_type'], ['customer', 'both'], true))->values();
        return $this->paginateCollection($rows, $page, $perPage, $base['columns'], ['total_receivable' => round($rows->sum('receivable'), 2)]);
    }

    public function supplierPayables(array $f, int $page, int $perPage): array
    {
        $base = $this->partyOutstandingReport(array_merge($f, ['party_type' => null]), 1, PHP_INT_MAX);
        $rows = collect($base['rows'])->filter(fn ($r) => $r['payable'] > 0 && in_array($r['party_type'], ['supplier', 'both'], true))->values();
        return $this->paginateCollection($rows, $page, $perPage, $base['columns'], ['total_payable' => round($rows->sum('payable'), 2)]);
    }

    /** Customer ledger (receivable book). */
    public function customerLedger(Party $party, array $f, int $page, int $perPage): array
    {
        return $this->partyLedger($party, LedgerService::BOOK_RECEIVABLE, $f, $page, $perPage);
    }

    /** Supplier ledger (payable book). */
    public function supplierLedger(Party $party, array $f, int $page, int $perPage): array
    {
        return $this->partyLedger($party, LedgerService::BOOK_PAYABLE, $f, $page, $perPage);
    }

    /** Party transaction history (both books). */
    public function partyTransactionHistory(Party $party, array $f, int $page, int $perPage): array
    {
        return $this->partyLedger($party, null, $f, $page, $perPage);
    }

    private function partyLedger(Party $party, ?string $book, array $f, int $page, int $perPage): array
    {
        $selectedBook = $book ?? ($party->party_type === Party::TYPE_BOTH ? LedgerService::BOOK_ALL : ($party->party_type === Party::TYPE_SUPPLIER ? LedgerService::BOOK_PAYABLE : LedgerService::BOOK_RECEIVABLE));
        $statement = $this->ledger->statement(
            $party,
            $selectedBook,
            $f['from'] ?? null,
            $f['to'] ?? null,
            false,
            $f['type'] ?? null,
            $f['search'] ?? null
        );

        $rows = $statement['rows']->map(function (array $row) {
            $row['truck_no'] = $row['truck_no'] ?: ($row['is_pending_soda'] && $row['due_date_short'] ? $row['due_date_short'] : '—');
            $row['description'] = $row['detail'] !== $row['description']
                ? $row['detail'].' ('.$row['description'].')'
                : $row['description'];

            return $row;
        });

        $totals = [
            'debit' => $statement['total_debit'],
            'credit' => $statement['total_credit'],
            'closing' => $statement['closing'],
        ];

        $summary = $this->ledger->summary($party);

        $columns = [
            'date' => 'Date',
            'transaction_id' => 'Ref',
            'type' => 'Type',
            'description' => 'Detail',
            'truck_no' => 'Truck No',
            'weight' => 'Weight',
            'rate' => 'Rate',
            'debit' => 'Debit',
            'credit' => 'Credit',
            'running_balance' => 'Balance',
        ];

        $paged = $this->paginateCollection($rows, $page, $perPage, $columns, $totals);
        $paged['ledger_summary'] = $summary;
        return $paged;
    }

    /* ======================================================================
       Cash & Payments
       ====================================================================== */

    /**
     * Cash and bank balances come from the account-level balances maintained
     * by CashAccountService. Cash and bank are never mixed, so neither figure
     * becomes negative just because the other account type has activity.
     */
    public function cashPosition(?string $to): array
    {
        $totals = $this->accounts->totals();

        $bank = round((float) $totals['bank_balance'], 2);
        $cash = round((float) $totals['cash_balance'], 2);
        $total = round((float) $totals['balance'], 2);

        return ['cash' => $cash, 'bank' => $bank, 'total' => $total];
    }

    public function cashBook(array $f, int $page, int $perPage): array { return $this->book('cash', $f, $page, $perPage); }
    public function bankBook(array $f, int $page, int $perPage): array { return $this->book('bank', $f, $page, $perPage); }

    private function book(string $type, array $f, int $page, int $perPage): array
    {
        $accounts = CashAccount::query()->where('account_type', $type)->get();
        $accountIds = $accounts->pluck('id')->all();

        $opening = (float) $accounts->sum('opening_balance');

        // opening balance as of `from`
        $openingBalance = $opening;
        if (! empty($f['from'])) {
            $asOf = Carbon::parse($f['from'])->subDay()->toDateString();
            $receivedBefore = SalePayment::query()->whereIn('account_id', $accountIds)->whereDate('payment_date', '<=', $asOf)->sum('amount');
            $paidBefore = PurchasePayment::query()->whereIn('account_id', $accountIds)->whereDate('payment_date', '<=', $asOf)->sum('amount');
            $brokerBefore = Schema::hasTable('broker_payments')
                ? BrokerPayment::query()->completed()->whereIn('account_id', $accountIds)->whereDate('payment_date', '<=', $asOf)->sum('amount')
                : 0.0;
            $openingBalance = round($opening + (float) $receivedBefore - (float) $paidBefore - (float) $brokerBefore, 2);
        }

        $received = SalePayment::query()->whereIn('account_id', $accountIds)
            ->when(! empty($f['from']), fn ($q) => $q->whereDate('payment_date', '>=', $f['from']))
            ->when(! empty($f['to']), fn ($q) => $q->whereDate('payment_date', '<=', $f['to']))
            ->with('party')->get();

        $paid = PurchasePayment::query()->whereIn('account_id', $accountIds)
            ->when(! empty($f['from']), fn ($q) => $q->whereDate('payment_date', '>=', $f['from']))
            ->when(! empty($f['to']), fn ($q) => $q->whereDate('payment_date', '<=', $f['to']))
            ->with('party')->get();

        $brokerPaid = Schema::hasTable('broker_payments')
            ? BrokerPayment::query()->completed()->whereIn('account_id', $accountIds)
                ->when(! empty($f['from']), fn ($q) => $q->whereDate('payment_date', '>=', $f['from']))
                ->when(! empty($f['to']), fn ($q) => $q->whereDate('payment_date', '<=', $f['to']))
                ->with('broker')->get()
            : collect();

        $rows = $received->map(fn (SalePayment $p) => [
            'date' => $p->payment_date?->format('Y-m-d'),
            'ref' => $p->transaction_number ?: $p->reference ?: '—',
            'party' => $p->party?->party_name ?? '—',
            'type' => str_starts_with((string) $p->method, 'refund') ? 'Sales Refund' : 'Receipt',
            'amount_in' => round((float) $p->amount, 2),
            'amount_out' => 0.0,
            'method' => $p->method,
        ])->concat($paid->map(fn (PurchasePayment $p) => [
            'date' => $p->payment_date?->format('Y-m-d'),
            'ref' => $p->transaction_number ?: $p->reference ?: '—',
            'party' => $p->party?->party_name ?? '—',
            'type' => str_starts_with((string) $p->method, 'refund') ? 'Supplier Refund' : 'Payment',
            'amount_in' => 0.0,
            'amount_out' => round((float) $p->amount, 2),
            'method' => $p->method,
        ]))->concat($brokerPaid->map(fn (BrokerPayment $p) => [
            'date' => $p->payment_date?->format('Y-m-d'),
            'ref' => $p->transaction_number ?: $p->reference ?: '—',
            'party' => ($p->broker?->broker_name ?? '—').' (Broker)',
            'type' => 'Broker Payout',
            'amount_in' => 0.0,
            'amount_out' => round((float) $p->amount, 2),
            'method' => $p->method,
        ]))->sortBy(['date'])->values();

        // running balance
        $balance = $openingBalance;
        $rows = $rows->map(function ($r) use (&$balance) {
            $balance = round($balance + $r['amount_in'] - $r['amount_out'], 2);
            $r['balance'] = $balance;
            return $r;
        });

        $search = $f['search'] ?? null;
        if ($search) {
            $rows = $rows->filter(fn ($r) => stripos($r['party'].' '.$r['ref'].' '.$r['type'], $search) !== false)->values();
        }

        $summary = ['opening' => round($openingBalance, 2), 'in' => round((float) $rows->sum('amount_in'), 2), 'out' => round((float) $rows->sum('amount_out'), 2), 'closing' => $balance];

        $columns = ['date' => 'Date', 'ref' => 'Reference', 'party' => 'Party', 'type' => 'Type', 'amount_in' => 'In', 'amount_out' => 'Out', 'method' => 'Method', 'balance' => 'Balance'];

        return $this->paginateCollection($rows, $page, $perPage, $columns, $summary);
    }

    public function paymentsReceived(array $f, int $page, int $perPage): array
    {
        return $this->payments($f, $page, $perPage, 'received');
    }

    public function paymentsPaid(array $f, int $page, int $perPage): array
    {
        return $this->payments($f, $page, $perPage, 'paid');
    }

    private function payments(array $f, int $page, int $perPage, string $kind): array
    {
        $model = $kind === 'received' ? SalePayment::class : PurchasePayment::class;

        $query = $model::query()->with(['party', 'account'])
            ->where('method', 'not like', 'credit_%')
            ->when(! empty($f['from']), fn ($q) => $q->whereDate('payment_date', '>=', $f['from']))
            ->when(! empty($f['to']), fn ($q) => $q->whereDate('payment_date', '<=', $f['to']))
            ->when(! empty($f['method']), fn ($q) => $q->where('method', $f['method']))
            ->when(! empty($f['account_id']), fn ($q) => $q->where('account_id', (int) $f['account_id']))
            ->when(! empty($f['search']), function ($q) use ($f) {
                $s = '%'.$f['search'].'%';
                $q->where(function ($w) use ($s) {
                    $w->where('transaction_number', 'like', $s)->orWhere('reference', 'like', $s)
                        ->orWhereHas('party', fn ($p) => $p->where('party_name', 'like', $s));
                });
            })
            ->orderByDesc('payment_date')->orderByDesc('id');

        $amountCol = 'amount';
        $summary = ['total_amount' => round((float) (clone $query)->sum($amountCol), 2)];

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $idLabel = $kind === 'received' ? 'sale_id' : 'purchase_id';
        $rows = collect($paginator->items())->map(function ($p) {
            return [
                'transaction_number' => $p->transaction_number ?: '—',
                'date' => $p->payment_date?->format('Y-m-d'),
                'party' => $p->party?->party_name ?? '—',
                'method' => $p->method,
                'account' => $p->account?->account_name ?? '—',
                'amount' => round((float) $p->amount, 2),
                'reference' => $p->reference ?? '—',
                'status' => $p->status ?? 'completed',
            ];
        });

        $columns = ['transaction_number' => 'Reference', 'date' => 'Date', 'party' => 'Party', 'method' => 'Method', 'account' => 'Account', 'amount' => 'Amount', 'reference' => 'Ref', 'status' => 'Status'];

        return $this->wrapPaginator($paginator, $rows, $columns, $summary);
    }

    public function paymentMethodReport(array $f): array
    {
        $received = SalePayment::query()
            ->when(! empty($f['from']), fn ($q) => $q->whereDate('payment_date', '>=', $f['from']))
            ->when(! empty($f['to']), fn ($q) => $q->whereDate('payment_date', '<=', $f['to']))
            ->selectRaw('method, COUNT(*) cnt, COALESCE(SUM(amount),0) total')->groupBy('method')->get()
            ->map(fn ($r) => ['method' => $r->method, 'received_count' => (int) $r->cnt, 'received_amount' => round((float) $r->total, 2), 'paid_count' => 0, 'paid_amount' => 0.0]);

        $paid = PurchasePayment::query()
            ->when(! empty($f['from']), fn ($q) => $q->whereDate('payment_date', '>=', $f['from']))
            ->when(! empty($f['to']), fn ($q) => $q->whereDate('payment_date', '<=', $f['to']))
            ->selectRaw('method, COUNT(*) cnt, COALESCE(SUM(amount),0) total')->groupBy('method')->get()
            ->map(fn ($r) => ['method' => $r->method, 'received_count' => 0, 'received_amount' => 0.0, 'paid_count' => (int) $r->cnt, 'paid_amount' => round((float) $r->total, 2)]);

        $brokerPaid = Schema::hasTable('broker_payments')
            ? BrokerPayment::query()->completed()
                ->when(! empty($f['from']), fn ($q) => $q->whereDate('payment_date', '>=', $f['from']))
                ->when(! empty($f['to']), fn ($q) => $q->whereDate('payment_date', '<=', $f['to']))
                ->selectRaw('method, COUNT(*) cnt, COALESCE(SUM(amount),0) total')->groupBy('method')->get()
                ->map(fn ($r) => ['method' => $r->method, 'received_count' => 0, 'received_amount' => 0.0, 'paid_count' => (int) $r->cnt, 'paid_amount' => round((float) $r->total, 2)])
            : collect();

        $merged = $received->concat($paid)->concat($brokerPaid)->groupBy('method')->map(function (Collection $items, string $method) {
            return [
                'method' => $method,
                'received_count' => $items->sum('received_count'),
                'received_amount' => round($items->sum('received_amount'), 2),
                'paid_count' => $items->sum('paid_count'),
                'paid_amount' => round($items->sum('paid_amount'), 2),
            ];
        })->sortByDesc(fn ($r) => $r['received_amount'] + $r['paid_amount'])->values();

        return $this->finalizeCollection($merged, ['method' => 'Method', 'received_count' => 'Received #', 'received_amount' => 'Received', 'paid_count' => 'Paid #', 'paid_amount' => 'Paid']);
    }

    public function accountWiseBalance(): array
    {
        $accounts = CashAccount::query()->orderBy('account_name')->get();
        $rows = $accounts->map(function (CashAccount $a) {
            $received = (float) SalePayment::query()->where('account_id', $a->id)->sum('amount');
            $paid = (float) PurchasePayment::query()->where('account_id', $a->id)->sum('amount')
                + (Schema::hasTable('broker_payments')
                    ? (float) BrokerPayment::query()->completed()->where('account_id', $a->id)->sum('amount')
                    : 0.0);
            return [
                'account' => $a->account_name,
                'type' => $a->account_type,
                'opening' => round((float) $a->opening_balance, 2),
                'received' => round($received, 2),
                'paid' => round($paid, 2),
                'balance' => $this->accounts->balance($a),
                'status' => $a->status,
            ];
        });

        return $this->finalizeCollection($rows, ['account' => 'Account', 'type' => 'Type', 'opening' => 'Opening', 'received' => 'Received', 'paid' => 'Paid', 'balance' => 'Balance', 'status' => 'Status']);
    }

    public function dailyCashFlow(array $f): array
    {
        $received = SalePayment::query()
            ->when(! empty($f['from']), fn ($q) => $q->whereDate('payment_date', '>=', $f['from']))
            ->when(! empty($f['to']), fn ($q) => $q->whereDate('payment_date', '<=', $f['to']))
            ->get(['payment_date', 'amount']);

        $paid = PurchasePayment::query()
            ->when(! empty($f['from']), fn ($q) => $q->whereDate('payment_date', '>=', $f['from']))
            ->when(! empty($f['to']), fn ($q) => $q->whereDate('payment_date', '<=', $f['to']))
            ->get(['payment_date', 'amount']);

        $brokerPaid = Schema::hasTable('broker_payments')
            ? BrokerPayment::query()->completed()
                ->when(! empty($f['from']), fn ($q) => $q->whereDate('payment_date', '>=', $f['from']))
                ->when(! empty($f['to']), fn ($q) => $q->whereDate('payment_date', '<=', $f['to']))
                ->get(['payment_date', 'amount'])
            : collect();

        $byDay = [];

        foreach ($received as $p) {
            $d = $p->payment_date?->format('Y-m-d') ?? '';
            $byDay[$d]['in'] = ($byDay[$d]['in'] ?? 0) + (float) $p->amount;
        }
        foreach ($paid as $p) {
            $d = $p->payment_date?->format('Y-m-d') ?? '';
            $byDay[$d]['out'] = ($byDay[$d]['out'] ?? 0) + (float) $p->amount;
        }
        foreach ($brokerPaid as $p) {
            $d = $p->payment_date?->format('Y-m-d') ?? '';
            $byDay[$d]['out'] = ($byDay[$d]['out'] ?? 0) + (float) $p->amount;
        }

        ksort($byDay);

        $rows = collect($byDay)->map(function ($v, $day) {
            $in = round($v['in'] ?? 0, 2); $out = round($v['out'] ?? 0, 2);
            return ['date' => $day, 'in' => $in, 'out' => $out, 'net' => round($in - $out, 2)];
        })->values();

        $summary = ['in' => round($rows->sum('in'), 2), 'out' => round($rows->sum('out'), 2), 'net' => round($rows->sum('in') - $rows->sum('out'), 2)];

        return ['rows' => $rows, 'columns' => ['date' => 'Date', 'in' => 'Cash In', 'out' => 'Cash Out', 'net' => 'Net'], 'summary' => $summary, 'totals' => $summary];
    }

    /* ======================================================================
       Profit & Loss
       ====================================================================== */

    public function profitAndLoss(string $from, string $to): array
    {
        // Sales revenue (confirmed, exclusive of cancelled; net of sales returns).
        $sales = (float) Sale::query()->where('status', Sale::STATUS_CONFIRMED)->betweenDates($from, $to)->sum('grand_total');
        $salesReturns = (float) SaleReturn::query()->approved()->betweenDates($from, $to)->sum('return_amount');
        $revenue = round($sales - $salesReturns, 2);

        // Cost of goods sold using EXISTING weighted-average cost (never sale price).
        $cogs = 0.0;
        $costReliable = true;
        $soldRows = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', Sale::STATUS_CONFIRMED)
            ->whereDate('sales.sale_date', '>=', $from)->whereDate('sales.sale_date', '<=', $to)
            ->selectRaw('sale_items.product_id, COALESCE(SUM(sale_items.quantity),0) qty')
            ->groupBy('sale_items.product_id')->get();

        if ($soldRows->isNotEmpty()) {
            $products = Product::query()->with('stock')->whereIn('id', $soldRows->pluck('product_id'))->get()->keyBy('id');
            foreach ($soldRows as $row) {
                $product = $products->get($row->product_id);
                if (! $product) { $costReliable = false; continue; }
                $avg = $this->valuation->averageCost($product);
                if ($avg <= 0) { $costReliable = false; }
                $cogs += (float) $row->qty * $avg;
            }
        }
        // Returned goods reverse the COGS recognised when they were sold, at
        // the weighted-average cost stored on each return line.
        $cogsReversal = (float) DB::table('sale_return_items')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->where('sale_returns.status', SaleReturn::STATUS_APPROVED)
            ->whereDate('sale_returns.return_date', '>=', $from)
            ->whereDate('sale_returns.return_date', '<=', $to)
            ->sum(DB::raw('sale_return_items.quantity * sale_return_items.unit_cost'));
        $cogs = round($cogs - $cogsReversal, 2);

        // Operating expenses. Source = ACTUAL expense records (Expense Management) in period,
        // PLUS manual expense-account journal entries that are NOT expense-generated (no double counting).
        // Purchase invoices are NOT expenses; supplier payments are NOT expenses; cancelled expenses excluded.
        $expenseAccounts = ChartOfAccount::query()->where('account_type', 'expense')->pluck('id');

        $expenseRecords = 0.0;
        $expenseCount = 0;
        $expenseCategoryBreakdown = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('expenses')) {
            $expenseRecords = round((float) \App\Models\Expense::query()
                ->where('status', \App\Models\Expense::STATUS_ACTIVE)
                ->whereDate('expense_date', '>=', $from)->whereDate('expense_date', '<=', $to)
                ->sum('amount'), 2);
            $expenseCount = \App\Models\Expense::query()
                ->where('status', \App\Models\Expense::STATUS_ACTIVE)
                ->whereDate('expense_date', '>=', $from)->whereDate('expense_date', '<=', $to)->count();
            $expenseCategoryBreakdown = app(\App\Services\ExpenseService::class)->categoryTotals($from, $to);
        }

        $manualExpenseJournal = round((float) JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.status', 'posted')
            ->whereIn('journal_lines.chart_account_id', $expenseAccounts)
            ->whereDate('journal_entries.entry_date', '>=', $from)
            ->whereDate('journal_entries.entry_date', '<=', $to)
            // exclude journal entries generated by Expense or Broker modules (counted once via domain records)
            ->where(function ($q) {
                $q->whereNull('journal_entries.reference')
                    ->orWhere(fn ($w) => $w->where('journal_entries.reference', 'not like', 'expense:%')
                        ->where('journal_entries.reference', 'not like', 'expense_reversal:%')
                        ->where('journal_entries.reference', 'not like', 'broker_commission:%')
                        ->where('journal_entries.reference', 'not like', 'broker_commission_reversal:%')
                        ->where('journal_entries.reference', 'not like', 'broker_payment:%')
                        ->where('journal_entries.reference', 'not like', 'broker_payment_reversal:%')
                        ->where('journal_entries.reference', 'not like', 'broker_adjustment:%')
                        ->where('journal_entries.reference', 'not like', 'sale_return%')
                        ->where('journal_entries.reference', 'not like', 'purchase_return%'));
            })
            ->sum(DB::raw('journal_lines.debit - journal_lines.credit')), 2);

        $brokerCommissions = 0.0;
        if (Schema::hasTable('broker_commissions')) {
            $brokerCommissions = (float) BrokerCommission::query()
                ->confirmed()
                ->whereDate('commission_date', '>=', $from)
                ->whereDate('commission_date', '<=', $to)
                ->sum('commission_amount');

            if (Schema::hasTable('broker_ledger_adjustments')) {
                $brokerAdj = (float) DB::table('broker_ledger_adjustments')
                    ->whereDate('adjustment_date', '>=', $from)
                    ->whereDate('adjustment_date', '<=', $to)
                    ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'increase' THEN amount ELSE -amount END), 0) AS delta")
                    ->value('delta');
                $brokerCommissions += $brokerAdj;
            }
        }
        $brokerCommissions = round($brokerCommissions, 2);

        $operatingExpenses = round($expenseRecords + $manualExpenseJournal, 2);

        // Expense-cost account '3000 Purchases' is not a P&L expense here; purchases affect inventory, not directly P&L.
        $expensesTracked = $operatingExpenses > 0 || $expenseCount > 0 || $brokerCommissions > 0 || JournalLine::query()
            ->whereIn('chart_account_id', $expenseAccounts)->exists();

        $grossProfit = round($revenue - $cogs, 2);
        $netProfit = round($grossProfit - $operatingExpenses - $brokerCommissions, 2);

        $incompleteReasons = [];
        if (! $costReliable) {
            $incompleteReasons[] = 'Some sold products lack reliable cost data; COGS may be understated.';
        }
        if ($soldRows->isNotEmpty()) {
            $incompleteReasons[] = 'Sale-time cost is not stored per line; COGS uses current weighted-average cost.';
        }
        if (! $expensesTracked) {
            $incompleteReasons[] = 'No operating expenses recorded in accounting for this period; expense data is incomplete.';
        }

        return [
            'sales_revenue' => $revenue,
            'gross_sales' => round($sales, 2),
            'sales_returns' => round($salesReturns, 2),
            'cogs_reversal' => round($cogsReversal, 2),
            'cost_of_goods_sold' => $cogs,
            'gross_profit' => $grossProfit,
            'operating_expenses' => $operatingExpenses,
            'broker_commissions' => $brokerCommissions,
            'net_profit' => $netProfit,
            'cost_reliable' => $costReliable,
            'expenses_tracked' => $expensesTracked,
            'total_expenses' => $operatingExpenses,
            'expense_count' => $expenseCount,
            'expense_category_breakdown' => $expenseCategoryBreakdown,
            'incomplete' => ! empty($incompleteReasons),
            'incomplete_reasons' => $incompleteReasons,
        ];
    }

    /* ======================================================================
       Returns availability
       ====================================================================== */

    public function returnsAvailable(string $kind): bool
    {
        $query = $kind === 'sale'
            ? SaleReturn::query()->approved()
            : PurchaseReturn::query()->approved();

        return $query->exists();
    }

    /* ======================================================================
       Brokers
       ====================================================================== */

    public function brokerSummary(array $f, int $page = 1, int $perPage = 15): array
    {
        if (! Schema::hasTable('brokers')) {
            return $this->finalizeCollection(collect(), []);
        }

        $brokers = Broker::query()
            ->when(($f['search'] ?? '') !== '', fn (Builder $q) => $q->search($f['search']))
            ->when(! empty($f['broker_id']), fn (Builder $q) => $q->where('id', (int) $f['broker_id']))
            ->orderBy('broker_name')
            ->get();

        $commQuery = BrokerCommission::query()->confirmed();
        if (! empty($f['from'])) {
            $commQuery->whereDate('commission_date', '>=', $f['from']);
        }
        if (! empty($f['to'])) {
            $commQuery->whereDate('commission_date', '<=', $f['to']);
        }
        $commStats = $commQuery
            ->selectRaw('broker_id, COUNT(*) AS deal_count, COALESCE(SUM(deal_amount), 0) AS deal_volume, COALESCE(SUM(commission_amount), 0) AS commission_total, COALESCE(SUM(paid_amount), 0) AS paid_on_comm, COALESCE(SUM(due_amount), 0) AS due_on_comm')
            ->groupBy('broker_id')
            ->get()
            ->keyBy('broker_id');

        $payQuery = BrokerPayment::query()->completed();
        if (! empty($f['from'])) {
            $payQuery->whereDate('payment_date', '>=', $f['from']);
        }
        if (! empty($f['to'])) {
            $payQuery->whereDate('payment_date', '<=', $f['to']);
        }
        $paidStats = $payQuery
            ->selectRaw('broker_id, COALESCE(SUM(amount), 0) AS total_paid')
            ->groupBy('broker_id')
            ->pluck('total_paid', 'broker_id');

        $brokerLedger = app(BrokerLedgerService::class);

        $rows = $brokers->map(function (Broker $b) use ($commStats, $paidStats, $brokerLedger) {
            $stat = $commStats->get($b->id);
            $summary = $brokerLedger->summary($b);

            return [
                'broker_code' => $b->broker_code,
                'broker_name' => $b->broker_name,
                'applicable_on' => ucfirst($b->applicable_on),
                'deals' => (int) ($stat->deal_count ?? 0),
                'deal_volume' => round((float) ($stat->deal_volume ?? 0), 2),
                'commission_earned' => round((float) ($stat->commission_total ?? 0), 2),
                'paid_in_period' => round((float) ($paidStats[$b->id] ?? 0), 2),
                'current_payable' => $summary['current_payable'],
                'status' => $b->status,
            ];
        });

        $summary = [
            'deal_volume' => round((float) $rows->sum('deal_volume'), 2),
            'commission_earned' => round((float) $rows->sum('commission_earned'), 2),
            'paid_in_period' => round((float) $rows->sum('paid_in_period'), 2),
            'current_payable' => round((float) $rows->sum('current_payable'), 2),
        ];

        $columns = [
            'broker_code' => 'Code',
            'broker_name' => 'Broker',
            'applicable_on' => 'Scope',
            'deals' => 'Deals',
            'deal_volume' => 'Deal Volume',
            'commission_earned' => 'Commission',
            'paid_in_period' => 'Paid (Period)',
            'current_payable' => 'Current Payable',
            'status' => 'Status',
        ];

        return $this->paginateCollection($rows, $page, $perPage, $columns, $summary);
    }

    public function brokerCommissions(array $f, int $page = 1, int $perPage = 15): array
    {
        if (! Schema::hasTable('broker_commissions')) {
            return $this->finalizeCollection(collect(), []);
        }

        $query = BrokerCommission::query()
            ->with(['broker', 'sale', 'purchase', 'party'])
            ->confirmed()
            ->betweenDates($f['from'] ?? null, $f['to'] ?? null)
            ->when(! empty($f['broker_id']), fn (Builder $q) => $q->where('broker_id', (int) $f['broker_id']))
            ->when(! empty($f['payment_status']) && in_array($f['payment_status'], self::PAYMENT_STATUSES, true),
                fn (Builder $q) => $q->where('payment_status', $f['payment_status']))
            ->when(($f['search'] ?? '') !== '', fn (Builder $q) => $q->search($f['search']))
            ->orderByDesc('commission_date')
            ->orderByDesc('id');

        $summaryQuery = clone $query;
        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $rows = collect($paginator->items())->map(fn (BrokerCommission $c) => [
            'commission_number' => $c->commission_number,
            'date' => $c->commission_date?->format('Y-m-d'),
            'broker' => $c->broker?->broker_name ?? '—',
            'source' => $c->sourceLabel(),
            'invoice' => $c->sourceInvoiceNumber(),
            'party' => $c->party?->party_name ?? '—',
            'deal_amount' => round((float) $c->deal_amount, 2),
            'rate' => ucfirst($c->commission_type).' ('.number_format((float) $c->commission_rate, 2).')',
            'commission' => round((float) $c->commission_amount, 2),
            'paid' => round((float) $c->paid_amount, 2),
            'due' => round((float) $c->due_amount, 2),
            'payment_status' => $c->payment_status,
        ]);

        $all = $summaryQuery->reorder()->withoutEagerLoads()->get(['deal_amount', 'commission_amount', 'paid_amount', 'due_amount']);
        $summary = [
            'count' => $all->count(),
            'deal_volume' => round((float) $all->sum('deal_amount'), 2),
            'total_commission' => round((float) $all->sum('commission_amount'), 2),
            'total_paid' => round((float) $all->sum('paid_amount'), 2),
            'total_due' => round((float) $all->sum('due_amount'), 2),
        ];

        $columns = [
            'commission_number' => 'Comm #',
            'date' => 'Date',
            'broker' => 'Broker',
            'source' => 'Source',
            'invoice' => 'Invoice',
            'party' => 'Party',
            'deal_amount' => 'Deal Amount',
            'rate' => 'Rule',
            'commission' => 'Commission',
            'paid' => 'Paid',
            'due' => 'Due',
            'payment_status' => 'Status',
        ];

        return $this->wrapPaginator($paginator, $rows, $columns, $summary);
    }

    public function brokerPayments(array $f, int $page = 1, int $perPage = 15): array
    {
        if (! Schema::hasTable('broker_payments')) {
            return $this->finalizeCollection(collect(), []);
        }

        $query = BrokerPayment::query()
            ->with(['broker', 'account'])
            ->completed()
            ->betweenDates($f['from'] ?? null, $f['to'] ?? null)
            ->when(! empty($f['broker_id']), fn (Builder $q) => $q->where('broker_id', (int) $f['broker_id']))
            ->when(! empty($f['account_id']), fn (Builder $q) => $q->where('account_id', (int) $f['account_id']))
            ->when(! empty($f['method']), fn (Builder $q) => $q->where('method', $f['method']))
            ->when(($f['search'] ?? '') !== '', function (Builder $q) use ($f) {
                $s = '%'.$f['search'].'%';
                $q->where(function (Builder $w) use ($s) {
                    $w->where('transaction_number', 'like', $s)
                        ->orWhere('reference', 'like', $s)
                        ->orWhereHas('broker', fn (Builder $b) => $b->where('broker_name', 'like', $s)->orWhere('broker_code', 'like', $s));
                });
            })
            ->orderByDesc('payment_date')
            ->orderByDesc('id');

        $summary = [
            'count' => (clone $query)->count(),
            'total_paid' => round((float) (clone $query)->sum('amount'), 2),
        ];

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $rows = collect($paginator->items())->map(fn (BrokerPayment $p) => [
            'transaction_number' => $p->transaction_number,
            'date' => $p->payment_date?->format('Y-m-d'),
            'broker' => $p->broker?->broker_name ?? '—',
            'method' => $p->method,
            'account' => $p->account?->account_name ?? '—',
            'amount' => round((float) $p->amount, 2),
            'reference' => $p->reference ?? '—',
            'status' => $p->status,
        ]);

        $columns = [
            'transaction_number' => 'Voucher #',
            'date' => 'Date',
            'broker' => 'Broker',
            'method' => 'Method',
            'account' => 'Account',
            'amount' => 'Amount',
            'reference' => 'Reference',
            'status' => 'Status',
        ];

        return $this->wrapPaginator($paginator, $rows, $columns, $summary);
    }

    public function brokerLedgerReport(Broker $broker, array $f, int $page = 1, int $perPage = 15): array
    {
        $ledger = app(BrokerLedgerService::class);
        $rows = $ledger->transactions(
            $broker,
            $f['from'] ?? null,
            $f['to'] ?? null,
            $f['type'] ?: null,
            $f['search'] ?: null
        );

        $summary = [
            'debit' => round((float) $rows->sum('debit'), 2),
            'credit' => round((float) $rows->sum('credit'), 2),
            'current_payable' => $ledger->summary($broker)['current_payable'],
        ];

        $columns = [
            'date' => 'Date',
            'transaction_id' => 'Ref',
            'type' => 'Type',
            'description' => 'Description',
            'debit' => 'Debit',
            'credit' => 'Credit',
            'running_balance' => 'Balance',
        ];

        return $this->paginateCollection($rows, $page, $perPage, $columns, $summary);
    }

    /* ======================================================================
       Helpers
       ====================================================================== */

    public function categories(): Collection { return Category::query()->orderBy('category_name')->get(['id', 'category_name']); }
    public function products(): Collection { return Product::query()->orderBy('product_name')->get(['id', 'product_name', 'sku']); }
    public function parties(): Collection { return Party::query()->orderBy('party_name')->get(['id', 'party_name', 'party_code', 'party_type']); }
    public function brokers(): Collection { return Schema::hasTable('brokers') ? Broker::query()->orderBy('broker_name')->get(['id', 'broker_name', 'broker_code']) : collect(); }
    public function customers(): Collection { return Party::query()->whereIn('party_type', ['customer', 'both'])->orderBy('party_name')->get(['id', 'party_name', 'party_code']); }
    public function suppliers(): Collection { return Party::query()->whereIn('party_type', ['supplier', 'both'])->orderBy('party_name')->get(['id', 'party_name', 'party_code']); }
    public function accounts(): Collection { return CashAccount::query()->orderBy('account_name')->get(['id', 'account_name', 'account_type']); }
    public function paymentMethods(): array { return ['cash', 'bank_transfer', 'cheque', 'online', 'adjustment']; }

    private function groupAggregate(Collection $rows, callable $keyFn, string $countKey, array $sums, string $keyName): Collection
    {
        $grouped = [];

        foreach ($rows as $row) {
            $key = (string) $keyFn($row);
            if (! isset($grouped[$key])) {
                $grouped[$key] = [$keyName => $key, $countKey => 0];
                foreach ($sums as $name => $_) $grouped[$key][$name] = 0.0;
            }
            $grouped[$key][$countKey]++;
            foreach ($sums as $name => $fn) $grouped[$key][$name] += (float) $fn($row);
        }

        ksort($grouped);

        return collect(array_values($grouped))->map(function ($g) use ($sums) {
            foreach ($sums as $name => $_) $g[$name] = round($g[$name], 2);
            return $g;
        });
    }

    private function finalizeGrouped(Collection $grouped, array $columns): array
    {
        $summary = [];
        foreach (array_keys($columns) as $col) {
            if (in_array($col, ['key'], true)) continue;
            $summary[$col] = round((float) $grouped->sum($col), 2);
        }
        return $this->finalizeCollection($grouped, $columns, $summary);
    }

    private function finalizeCollection(Collection $rows, array $columns, array $summary = []): array
    {
        if ($summary === []) {
            foreach (array_keys($columns) as $col) {
                if (is_numeric($rows->first()[$col] ?? null) || $rows->contains(fn ($r) => is_numeric($r[$col] ?? null))) {
                    $summary[$col] = round((float) $rows->sum($col), 2);
                }
            }
        }
        return ['rows' => $rows->values(), 'columns' => $columns, 'summary' => $summary, 'totals' => $summary];
    }

    private function paginate(Builder $query, int $page, int $perPage, callable $map, array $f, array $columns): array
    {
        $summaryQuery = clone $query;
        // clear any ordering/limiting so aggregate summary is over the full filtered set
        $paginator = $query->paginate($perPage, ['*'], 'page', $page);
        $rows = collect($paginator->items())->map($map);

        // summary over full filtered set (clear ordering/pagination; sum in PHP for cross-DB safety)
        $all = $summaryQuery->reorder()->withoutEagerLoads()
            ->get(['subtotal', 'discount_amount', 'grand_total', 'paid_amount', 'due_amount']);

        $summary = [
            'count' => $all->count(),
            'subtotal' => round((float) $all->sum('subtotal'), 2),
            'discount' => round((float) $all->sum('discount_amount'), 2),
            'grand_total' => round((float) $all->sum('grand_total'), 2),
            'paid' => round((float) $all->sum('paid_amount'), 2),
            'due' => round((float) $all->sum('due_amount'), 2),
        ];

        return $this->wrapPaginator($paginator, $rows, $columns, $summary);
    }

    private function paginateCollection(Collection $rows, int $page, int $perPage, array $columns, array $summary = []): array
    {
        $perPage = max(1, $perPage);
        $page = max(1, $page);
        $total = $rows->count();

        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $total,
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        return [
            'rows' => $paginator->items(),
            'paginator' => $paginator,
            'all_rows' => $rows,
            'columns' => $columns,
            'summary' => $summary,
            'totals' => $summary,
        ];
    }

    public function itemStockReport(array $f, int $page, int $perPage): array
    {
        $search = strtolower(trim((string) ($f['search'] ?? '')));

        $products = Product::query()
            ->with(['category', 'unit', 'stock'])
            ->when(! empty($f['category_id']), fn ($q) => $q->where('category_id', $f['category_id']))
            ->when(! empty($f['product_id']), fn ($q) => $q->where('id', $f['product_id']))
            ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub
                ->where('product_name', 'like', '%'.$search.'%')
                ->orWhere('sku', 'like', '%'.$search.'%')))
            ->orderBy('product_name')
            ->get();

        $inByProduct = DB::table('stock_movements')
            ->groupBy('product_id')
            ->selectRaw("product_id, SUM(CASE WHEN reference_type != 'sale_reversal' AND quantity > 0 THEN quantity ELSE 0 END) + SUM(CASE WHEN reference_type = 'purchase_reversal' THEN quantity ELSE 0 END) as qty")
            ->pluck('qty', 'product_id');

        $outByProduct = DB::table('stock_movements')
            ->groupBy('product_id')
            ->selectRaw("product_id, SUM(CASE WHEN reference_type != 'purchase_reversal' AND quantity < 0 THEN -quantity ELSE 0 END) - SUM(CASE WHEN reference_type = 'sale_reversal' THEN quantity ELSE 0 END) as qty")
            ->pluck('qty', 'product_id');

        $lotsByProduct = WarehouseStock::query()
            ->with('lot')
            ->where('quantity', '>', 0)
            ->get()
            ->groupBy('product_id');

        $lotMovements = DB::table('stock_movements')
            ->whereNotNull('lot_id')
            ->groupBy('product_id', 'lot_id')
            ->selectRaw('product_id, lot_id, SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END) as qty_in, SUM(CASE WHEN quantity < 0 THEN -quantity ELSE 0 END) as qty_out')
            ->get()
            ->groupBy('product_id');

        $rows = $products->map(function (Product $p) use ($inByProduct, $outByProduct, $lotsByProduct, $lotMovements) {
            $current = (float) ($p->stock?->quantity ?? 0);
            $avgCost = $this->valuation->averageCost($p);
            $value = round($current * $avgCost, 2);

            $movMap = ($lotMovements[$p->id] ?? collect())->keyBy('lot_id');
            $prodWh = $lotsByProduct[$p->id] ?? collect();
            $hasRealLots = $prodWh->contains(fn ($ws) => $ws->lot !== null);
            $lotRows = $hasRealLots
                ? $prodWh->groupBy('lot_id')
                    ->map(function ($group, $lotId) use ($movMap, $avgCost) {
                        $lot = $group->first()->lot;
                        $curr = round((float) $group->sum('quantity'), 3);
                        $mov = $lot ? ($movMap[$lotId] ?? null) : null;
                        $lotPrice = ($lot && $lot->purchase_price !== null) ? (float) $lot->purchase_price : $avgCost;
                        $qtyIn = round((float) ($mov->qty_in ?? 0), 3);
                        $qtyOut = round((float) ($mov->qty_out ?? 0), 3);
                        if ($lot && $qtyIn == 0.0 && $curr > 0) {
                            $qtyIn = round((float) DB::table('purchase_items')
                                ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                                ->where('purchase_items.lot_id', $lotId)
                                ->where('purchases.status', '!=', 'cancelled')
                                ->sum(DB::raw('COALESCE(purchase_items.base_quantity, purchase_items.quantity)')), 3);
                        }

                        return [
                            'lot_number' => $lot ? $lot->lot_number : 'Without Lot',
                            'opening' => 0.0,
                            'total_in' => $qtyIn,
                            'total_out' => $qtyOut,
                            'current_stock' => $curr,
                            'stock_value' => round($curr * $lotPrice, 2),
                        ];
                    })
                    ->values()
                    ->all()
                : [];

            return [
                'sku' => $p->sku,
                'product' => $p->product_name,
                'category' => $p->category?->category_name ?? '—',
                'unit' => $p->unit?->short_name ?? '—',
                'opening' => round((float) $p->opening_stock, 3),
                'total_in' => round((float) ($inByProduct[$p->id] ?? 0), 3),
                'total_out' => round((float) ($outByProduct[$p->id] ?? 0), 3),
                'current_stock' => round($current, 3),
                'stock_value' => $value,
                'lots' => $lotRows,
            ];
        });

        $columns = [
            'sku' => 'SKU',
            'product' => 'Product',
            'lot' => 'Lot #',
            'category' => 'Category',
            'unit' => 'Unit',
            'opening' => 'Opening',
            'total_in' => 'Total In',
            'total_out' => 'Total Out',
            'current_stock' => 'Current Stock',
            'stock_value' => 'Stock Value',
            'lots' => 'Lots',
        ];

        $summary = [
            'items' => $rows->count(),
            'total_stock' => round((float) $rows->sum('current_stock'), 3),
            'total_value' => round((float) $rows->sum('stock_value'), 2),
        ];

        return $this->paginateCollection($rows, $page, $perPage, $columns, $summary);
    }

    public function warehouseStockReport(array $f, int $page, int $perPage): array
    {
        if (! Schema::hasTable('warehouse_stocks')) {
            return $this->paginateCollection(collect(), $page, $perPage, [], []);
        }

        $search = strtolower(trim((string) ($f['search'] ?? '')));

        $rows = WarehouseStock::query()
            ->with(['warehouse', 'product.unit', 'product.category', 'lot'])
            ->where('quantity', '>', 0)
            ->when(! empty($f['product_id']), fn ($q) => $q->where('product_id', $f['product_id']))
            ->when($search !== '', function ($q) use ($search) {
                $q->whereHas('product', fn ($pq) => $pq->where('product_name', 'like', '%'.$search.'%')->orWhere('sku', 'like', '%'.$search.'%'))
                    ->orWhereHas('warehouse', fn ($wq) => $wq->where('name', 'like', '%'.$search.'%'));
            })
            ->get()
            ->groupBy(fn (WarehouseStock $ws) => $ws->warehouse_id.'-'.$ws->product_id)
            ->map(function ($group) {
                $first = $group->first();
                $product = $first->product;
                $avgCost = $product ? $this->valuation->averageCost($product) : 0.0;

                $hasRealLots = $group->contains(fn (WarehouseStock $ws) => $ws->lot !== null);
                $lotRows = $hasRealLots
                    ? $group->map(function (WarehouseStock $ws) use ($avgCost) {
                        $curr = round((float) $ws->quantity, 3);
                        $lotPrice = ($ws->lot && $ws->lot->purchase_price !== null) ? (float) $ws->lot->purchase_price : $avgCost;

                        return [
                            'lot_number' => $ws->lot ? $ws->lot->lot_number : 'Without Lot',
                            'opening' => 0.0,
                            'total_in' => $curr,
                            'total_out' => 0.0,
                            'current_stock' => $curr,
                            'stock_value' => round($curr * $lotPrice, 2),
                        ];
                    })->values()->all()
                    : [];

                return [
                    'warehouse' => $first->warehouse?->name ?? '—',
                    'code' => $first->warehouse?->code ?? '—',
                    'sku' => $product?->sku ?? '—',
                    'product' => $product?->product_name ?? '—',
                    'category' => $product?->category?->category_name ?? '—',
                    'unit' => $product?->unit?->short_name ?? '—',
                    'quantity' => round((float) $group->sum('quantity'), 3),
                    'lots' => $lotRows,
                ];
            })
            ->values();

        $columns = [
            'warehouse' => 'Warehouse',
            'code' => 'Code',
            'sku' => 'SKU',
            'product' => 'Product',
            'category' => 'Category',
            'unit' => 'Unit',
            'quantity' => 'Quantity',
            'lots' => 'Lots',
        ];

        $summary = [
            'rows' => $rows->count(),
            'total_quantity' => round((float) $rows->sum('quantity'), 3),
        ];

        return $this->paginateCollection($rows, $page, $perPage, $columns, $summary);
    }

    public function chequeReport(array $f, int $page, int $perPage): array
    {
        if (! Schema::hasTable('cheques')) {
            return $this->paginateCollection(collect(), $page, $perPage, [], []);
        }

        $rows = Cheque::query()
            ->with(['party', 'cashAccount'])
            ->when(! empty($f['party_id']), fn ($q) => $q->where('party_id', $f['party_id']))
            ->when(! empty($f['from']), fn ($q) => $q->whereDate('cheque_date', '>=', $f['from']))
            ->when(! empty($f['to']), fn ($q) => $q->whereDate('cheque_date', '<=', $f['to']))
            ->when($f['search'] ?? '', fn ($q, $search) => $q->where('cheque_number', 'like', '%'.$search.'%')
                ->orWhereHas('party', fn ($pq) => $pq->where('party_name', 'like', '%'.$search.'%')))
            ->orderBy('cheque_date')
            ->get()
            ->map(fn (Cheque $c) => [
                'cheque_number' => $c->cheque_number,
                'type' => ucfirst($c->cheque_type),
                'party' => $c->party?->party_name ?? '—',
                'bank' => $c->bank_name ?: ($c->cashAccount?->account_name ?? '—'),
                'cheque_date' => $c->cheque_date->format('Y-m-d'),
                'amount' => round((float) $c->amount, 2),
                'status' => ucfirst($c->status),
            ]);

        $columns = [
            'cheque_number' => 'Cheque #',
            'type' => 'Type',
            'party' => 'Party',
            'bank' => 'Bank / Account',
            'cheque_date' => 'Cheque Date',
            'amount' => 'Amount',
            'status' => 'Status',
        ];

        $summary = [
            'count' => $rows->count(),
            'total_amount' => round((float) $rows->sum('amount'), 2),
        ];

        return $this->paginateCollection($rows, $page, $perPage, $columns, $summary);
    }

    public function stockCleaningReport(array $f, int $page, int $perPage): array
    {
        if (! Schema::hasTable('stock_cleanings')) {
            return $this->paginateCollection(collect(), $page, $perPage, [], []);
        }

        $query = StockCleaning::query()
            ->with(['sourceProduct', 'cleanedProduct', 'byproductProduct', 'dalProduct'])
            ->when($f['from'] ?? null, fn ($q, $from) => $q->whereDate('cleaning_date', '>=', $from))
            ->when($f['to'] ?? null, fn ($q, $to) => $q->whereDate('cleaning_date', '<=', $to))
            ->when($f['product_id'] ?? null, function ($q, $pid) {
                $q->where(function ($sub) use ($pid) {
                    $sub->where('source_product_id', $pid)
                        ->orWhere('cleaned_product_id', $pid)
                        ->orWhere('byproduct_product_id', $pid)
                        ->orWhere('dal_product_id', $pid);
                });
            })
            ->when($f['search'] ?? '', function ($q, $search) {
                $q->where('batch_number', 'like', '%'.$search.'%')
                    ->orWhereHas('sourceProduct', fn ($sq) => $sq->where('product_name', 'like', '%'.$search.'%'))
                    ->orWhereHas('cleanedProduct', fn ($sq) => $sq->where('product_name', 'like', '%'.$search.'%'));
            })
            ->latest('cleaning_date')
            ->latest('id')
            ->get();

        $rows = $query->map(fn (StockCleaning $c) => [
            'batch' => $c->batch_number,
            'date' => $c->cleaning_date->format('Y-m-d'),
            'raw_product' => $c->sourceProduct?->product_name ?? '—',
            'input_qty' => round((float) $c->input_quantity, 3),
            'cleaned_product' => $c->cleanedProduct?->product_name ?? '—',
            'cleaned_qty' => round((float) $c->cleaned_quantity, 3),
            'curancet_product' => $c->byproductProduct?->product_name ?? '—',
            'curancet_qty' => round((float) $c->byproduct_quantity, 3),
            'dal_qty' => $c->has_milling ? round((float) $c->dal_quantity, 3) : 0.0,
            'wastage' => round((float) $c->wastage_quantity + (float) $c->milling_wastage_quantity, 3),
            'yield_pct' => $c->yieldPercentage().'%',
        ]);

        $columns = [
            'batch' => 'Batch #',
            'date' => 'Date',
            'raw_product' => 'Raw Product',
            'input_qty' => 'Raw Input',
            'cleaned_product' => 'Cleaned Product',
            'cleaned_qty' => 'Cleaned Qty',
            'curancet_product' => 'Curancet Product',
            'curancet_qty' => 'Curancet Qty',
            'dal_qty' => 'Dal Output',
            'wastage' => 'Total Wastage',
            'yield_pct' => 'Cleaned Yield',
        ];

        $summary = [
            'batches' => $rows->count(),
            'raw_input' => round((float) $rows->sum('input_qty'), 3),
            'cleaned_qty' => round((float) $rows->sum('cleaned_qty'), 3),
            'curancet_qty' => round((float) $rows->sum('curancet_qty'), 3),
            'dal_output' => round((float) $rows->sum('dal_qty'), 3),
            'total_wastage' => round((float) $rows->sum('wastage'), 3),
        ];

        return $this->paginateCollection($rows, $page, $perPage, $columns, $summary);
    }

    public function stockPackingReport(array $f, int $page, int $perPage): array
    {
        if (! Schema::hasTable('stock_cleanings')) {
            return $this->paginateCollection(collect(), $page, $perPage, [], []);
        }

        $query = StockCleaning::query()
            ->with(['packedProduct', 'cleanedProduct', 'dalProduct'])
            ->when($f['from'] ?? null, fn ($q, $from) => $q->whereDate('cleaning_date', '>=', $from))
            ->when($f['to'] ?? null, fn ($q, $to) => $q->whereDate('cleaning_date', '<=', $to))
            ->when($f['product_id'] ?? null, fn ($q, $pid) => $q->where('packed_product_id', $pid))
            ->when($f['search'] ?? '', fn ($q, $search) => $q->where('batch_number', 'like', '%'.$search.'%'))
            ->latest('cleaning_date')
            ->latest('id')
            ->get();

        $rows = $query->map(fn (StockCleaning $c) => [
            'batch' => $c->batch_number,
            'date' => $c->cleaning_date->format('Y-m-d'),
            'product' => ($c->packedProduct ?? ($c->has_milling ? $c->dalProduct : $c->cleanedProduct))?->product_name ?? '—',
            'mode' => ucfirst($c->packing_mode ?: 'loose'),
            'bag_weight' => $c->bag_weight ? round((float) $c->bag_weight, 3) : 0.0,
            'bag_count' => (int) $c->bag_count,
            'packed_qty' => round((float) $c->packed_quantity, 3),
            'loose_qty' => round((float) $c->loose_quantity, 3),
        ]);

        $columns = [
            'batch' => 'Batch #',
            'date' => 'Date',
            'product' => 'Final Product',
            'mode' => 'Packing Mode',
            'bag_weight' => 'Bag Weight (KG)',
            'bag_count' => 'Total Bags',
            'packed_qty' => 'Packed Qty',
            'loose_qty' => 'Loose Qty',
        ];

        $summary = [
            'batches' => $rows->count(),
            'total_bags' => (int) $rows->sum('bag_count'),
            'packed_qty' => round((float) $rows->sum('packed_qty'), 3),
            'loose_qty' => round((float) $rows->sum('loose_qty'), 3),
        ];

        return $this->paginateCollection($rows, $page, $perPage, $columns, $summary);
    }

    public function paymentDuesReport(array $f, int $page, int $perPage): array
    {
        $reminders = app(PaymentReminderService::class)->dueReminders(36500, null);
        $search = strtolower(trim((string) ($f['search'] ?? '')));

        $rows = $reminders['items']
            ->filter(function (array $item) use ($f, $search) {
                if (! empty($f['party_id']) && (int) $item['party_id'] !== (int) $f['party_id']) {
                    return false;
                }
                if (! empty($f['from']) && $item['due_date'] < $f['from']) {
                    return false;
                }
                if (! empty($f['to']) && $item['due_date'] > $f['to']) {
                    return false;
                }
                if ($search !== '' && ! str_contains(strtolower($item['invoice_number'].' '.$item['party_name']), $search)) {
                    return false;
                }

                return true;
            })
            ->map(fn (array $item) => [
                'type' => ucfirst($item['type']),
                'invoice' => $item['invoice_number'],
                'party' => $item['party_name'],
                'due_date' => $item['due_date'],
                'due_amount' => round((float) $item['due_amount'], 2),
                'status' => $item['badge'],
            ])
            ->values();

        $columns = [
            'type' => 'Type',
            'invoice' => 'Invoice #',
            'party' => 'Party',
            'due_date' => 'Due Date',
            'due_amount' => 'Due Amount',
            'status' => 'Status',
        ];

        $summary = [
            'count' => $rows->count(),
            'payable_due' => round((float) $rows->where('type', 'Payable')->sum('due_amount'), 2),
            'receivable_due' => round((float) $rows->where('type', 'Receivable')->sum('due_amount'), 2),
        ];

        return $this->paginateCollection($rows, $page, $perPage, $columns, $summary);
    }

    public function trialBalanceReport(array $f, int $page, int $perPage): array
    {
        $trial = app(JournalService::class)->trialBalance($f['from'] ?? null, $f['to'] ?? null);

        $rows = $trial['rows']->map(fn (array $r) => [
            'code' => $r['code'],
            'account' => $r['name'],
            'type' => $r['type'],
            'debit' => $r['debit'],
            'credit' => $r['credit'],
            'debit_balance' => $r['debit_balance'],
            'credit_balance' => $r['credit_balance'],
        ]);

        $columns = [
            'code' => 'Code',
            'account' => 'Account',
            'type' => 'Type',
            'debit' => 'Total Debit',
            'credit' => 'Total Credit',
            'debit_balance' => 'Debit Balance',
            'credit_balance' => 'Credit Balance',
        ];

        $summary = [
            'debit_balance' => $trial['total_debit_balance'],
            'credit_balance' => $trial['total_credit_balance'],
        ];

        return $this->paginateCollection($rows, $page, $perPage, $columns, $summary);
    }

    public function todoTasksReport(array $f, int $page, int $perPage): array
    {
        if (! Schema::hasTable('todos')) {
            return $this->paginateCollection(collect(), $page, $perPage, [], []);
        }

        $query = Todo::query()
            ->when($f['from'] ?? null, fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($f['to'] ?? null, fn ($q, $to) => $q->whereDate('created_at', '<=', $to))
            ->when($f['search'] ?? '', function ($q, $search) {
                $q->where(fn ($sub) => $sub->where('title', 'like', '%'.$search.'%')->orWhere('notes', 'like', '%'.$search.'%'));
            })
            ->orderBy('is_completed')
            ->orderBy('due_date')
            ->latest('id')
            ->get();

        $rows = $query->map(fn (Todo $t) => [
            'title' => $t->title,
            'priority' => ucfirst($t->priority),
            'due_date' => $t->due_date?->format('Y-m-d') ?? '—',
            'status' => $t->is_completed ? 'Completed' : ($t->isOverdue() ? 'Overdue' : ($t->isDueToday() ? 'Due Today' : 'Pending')),
            'completed_at' => $t->completed_at?->format('Y-m-d H:i') ?? '—',
        ]);

        $columns = [
            'title' => 'Task',
            'priority' => 'Priority',
            'due_date' => 'Due Date',
            'status' => 'Status',
            'completed_at' => 'Completed At',
        ];

        $summary = [
            'total' => $rows->count(),
            'pending' => $query->where('is_completed', false)->count(),
            'completed' => $query->where('is_completed', true)->count(),
        ];

        return $this->paginateCollection($rows, $page, $perPage, $columns, $summary);
    }

    private function wrapPaginator(LengthAwarePaginator $paginator, Collection $rows, array $columns, array $summary): array
    {
        return [
            'rows' => $rows->values(),
            'paginator' => $paginator,
            'columns' => $columns,
            'summary' => $summary,
            'totals' => $summary,
        ];
    }
}
