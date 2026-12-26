<?php

namespace App\Http\Controllers;

use App\Models\Broker;
use App\Models\CashAccount;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Services\ReportingService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Read-only Reports & Analytics. Reuses existing Sales, Purchases, Stock,
 * Payments, Party Ledger and Accounting data + calculations. Authorization is
 * delegated to the existing module policies (no parallel permission system).
 */
class ReportController extends Controller
{
    use AuthorizesRequests;

    /** Report catalogue. key => [title, group, model-for-policy, ability, view-info]. */
    private const REPORTS = [
        // Sales
        'sales-daily' => ['title' => 'Daily Sales Report', 'group' => 'Sales', 'model' => Sale::class, 'ability' => 'viewAny'],
        'sales-monthly' => ['title' => 'Monthly Sales Report', 'group' => 'Sales', 'model' => Sale::class, 'ability' => 'viewAny'],
        'sales-date-wise' => ['title' => 'Date-wise Sales Report', 'group' => 'Sales', 'model' => Sale::class, 'ability' => 'viewAny'],
        'sales-product-wise' => ['title' => 'Product-wise Sales Report', 'group' => 'Sales', 'model' => Sale::class, 'ability' => 'viewAny'],
        'sales-category-wise' => ['title' => 'Category-wise Sales Report', 'group' => 'Sales', 'model' => Sale::class, 'ability' => 'viewAny'],
        'sales-customer-wise' => ['title' => 'Customer-wise Sales Report', 'group' => 'Sales', 'model' => Sale::class, 'ability' => 'viewAny'],
        'sales-invoice' => ['title' => 'Sales Invoice Report', 'group' => 'Sales', 'model' => Sale::class, 'ability' => 'viewAny'],
        'sales-payment-status' => ['title' => 'Sales Payment Status Report', 'group' => 'Sales', 'model' => Sale::class, 'ability' => 'viewAny'],
        // Purchases
        'purchases-daily' => ['title' => 'Daily Purchase Report', 'group' => 'Purchases', 'model' => Purchase::class, 'ability' => 'viewAny'],
        'purchases-monthly' => ['title' => 'Monthly Purchase Report', 'group' => 'Purchases', 'model' => Purchase::class, 'ability' => 'viewAny'],
        'purchases-date-wise' => ['title' => 'Date-wise Purchase Report', 'group' => 'Purchases', 'model' => Purchase::class, 'ability' => 'viewAny'],
        'purchases-product-wise' => ['title' => 'Product-wise Purchase Report', 'group' => 'Purchases', 'model' => Purchase::class, 'ability' => 'viewAny'],
        'purchases-category-wise' => ['title' => 'Category-wise Purchase Report', 'group' => 'Purchases', 'model' => Purchase::class, 'ability' => 'viewAny'],
        'purchases-supplier-wise' => ['title' => 'Supplier-wise Purchase Report', 'group' => 'Purchases', 'model' => Purchase::class, 'ability' => 'viewAny'],
        'purchases-invoice' => ['title' => 'Purchase Invoice Report', 'group' => 'Purchases', 'model' => Purchase::class, 'ability' => 'viewAny'],
        'purchases-payment-status' => ['title' => 'Purchase Payment Status Report', 'group' => 'Purchases', 'model' => Purchase::class, 'ability' => 'viewAny'],
        // Stock
        'stock-current' => ['title' => 'Current Stock Report', 'group' => 'Stock', 'model' => Product::class, 'ability' => 'stockViewAny'],
        'item-stock-summary' => ['title' => 'Item Stock Report', 'group' => 'Stock', 'model' => Product::class, 'ability' => 'stockViewAny'],
        'warehouse-stock' => ['title' => 'Warehouse-wise Stock Report', 'group' => 'Stock', 'model' => Product::class, 'ability' => 'stockViewAny'],
        'stock-valuation' => ['title' => 'Stock Valuation Report', 'group' => 'Stock', 'model' => Product::class, 'ability' => 'stockViewAny'],
        'stock-in' => ['title' => 'Stock In Report', 'group' => 'Stock', 'model' => Product::class, 'ability' => 'stockViewAny'],
        'stock-out' => ['title' => 'Stock Out Report', 'group' => 'Stock', 'model' => Product::class, 'ability' => 'stockViewAny'],
        'stock-movements' => ['title' => 'Product Movement History', 'group' => 'Stock', 'model' => Product::class, 'ability' => 'stockViewAny'],
        'stock-low' => ['title' => 'Low Stock Report', 'group' => 'Stock', 'model' => Product::class, 'ability' => 'stockViewAny'],
        'stock-out-of-stock' => ['title' => 'Out of Stock Report', 'group' => 'Stock', 'model' => Product::class, 'ability' => 'stockViewAny'],
        'stock-category-wise' => ['title' => 'Category-wise Stock Report', 'group' => 'Stock', 'model' => Product::class, 'ability' => 'stockViewAny'],
        'stock-cleaning' => ['title' => 'Stock Cleaning & Yield Report', 'group' => 'Stock', 'model' => Product::class, 'ability' => 'stockViewAny'],
        'stock-packing' => ['title' => 'Bag & Loose Packing Report', 'group' => 'Stock', 'model' => Product::class, 'ability' => 'stockViewAny'],
        // Party / Ledger
        'customer-ledger' => ['title' => 'Customer Ledger Report', 'group' => 'Party', 'model' => Party::class, 'ability' => 'ledgerViewAny'],
        'supplier-ledger' => ['title' => 'Supplier Ledger Report', 'group' => 'Party', 'model' => Party::class, 'ability' => 'ledgerViewAny'],
        'customer-receivable' => ['title' => 'Customer Receivable Report', 'group' => 'Party', 'model' => Party::class, 'ability' => 'ledgerViewAny'],
        'supplier-payable' => ['title' => 'Supplier Payable Report', 'group' => 'Party', 'model' => Party::class, 'ability' => 'ledgerViewAny'],
        'party-outstanding' => ['title' => 'Party Outstanding Report', 'group' => 'Party', 'model' => Party::class, 'ability' => 'ledgerViewAny'],
        'party-transactions' => ['title' => 'Party Transaction History', 'group' => 'Party', 'model' => Party::class, 'ability' => 'ledgerViewAny'],
        // Cash & Payments
        'cash-book' => ['title' => 'Cash Book', 'group' => 'Cash', 'model' => CashAccount::class, 'ability' => 'viewAny'],
        'bank-book' => ['title' => 'Bank Book', 'group' => 'Cash', 'model' => CashAccount::class, 'ability' => 'viewAny'],
        'payments-received' => ['title' => 'Payment Received Report', 'group' => 'Cash', 'model' => CashAccount::class, 'ability' => 'viewAny'],
        'payments-paid' => ['title' => 'Payment Paid Report', 'group' => 'Cash', 'model' => CashAccount::class, 'ability' => 'viewAny'],
        'payment-method' => ['title' => 'Payment Method Report', 'group' => 'Cash', 'model' => CashAccount::class, 'ability' => 'viewAny'],
        'account-wise-balance' => ['title' => 'Account-wise Balance Report', 'group' => 'Cash', 'model' => CashAccount::class, 'ability' => 'viewAny'],
        'daily-cash-flow' => ['title' => 'Daily Cash Flow Report', 'group' => 'Cash', 'model' => CashAccount::class, 'ability' => 'viewAny'],
        'payment-dues' => ['title' => 'Payment Dues & Upcoming Report', 'group' => 'Cash', 'model' => CashAccount::class, 'ability' => 'viewAny'],
        'cheque-report' => ['title' => 'Cheque Management Report', 'group' => 'Cash', 'model' => CashAccount::class, 'ability' => 'viewAny'],
        // Operations
        'todo-tasks' => ['title' => 'To-Do & Follow-up Tasks Report', 'group' => 'Operations', 'model' => Product::class, 'ability' => 'stockViewAny'],
        // Profit & Loss & Trial Balance
        'profit-and-loss' => ['title' => 'Profit & Loss', 'group' => 'Finance', 'model' => Party::class, 'ability' => 'manageJournal'],
        'trial-balance' => ['title' => 'Trial Balance', 'group' => 'Finance', 'model' => Party::class, 'ability' => 'manageJournal'],
        // Brokers
        'broker-summary' => ['title' => 'Broker Summary Report', 'group' => 'Brokers', 'model' => Broker::class, 'ability' => 'viewAny'],
        'broker-commissions' => ['title' => 'Broker Commission Report', 'group' => 'Brokers', 'model' => Broker::class, 'ability' => 'viewAny'],
        'broker-payments' => ['title' => 'Broker Payment Report', 'group' => 'Brokers', 'model' => Broker::class, 'ability' => 'viewAny'],
        'broker-ledger' => ['title' => 'Broker Ledger Report', 'group' => 'Brokers', 'model' => Broker::class, 'ability' => 'viewAny'],
    ];

    public function __construct(private readonly ReportingService $reporting)
    {
    }

    /** Reports dashboard. */
    public function index(Request $request): View
    {
        // Reports dashboard spans modules; require read access to each (existing policies, no parallel system).
        $this->authorize('viewAny', Sale::class);
        $this->authorize('viewAny', Purchase::class);
        $this->authorize('viewAny', CashAccount::class);
        $this->authorize('stockViewAny', Product::class);
        $this->authorize('ledgerViewAny', Party::class);
        $this->authorize('manageJournal', Party::class);

        $range = $this->reporting->resolveRange($request->query());

        $from = $range['from'] ?? now()->startOfMonth()->toDateString();
        $to = $range['to'] ?? now()->endOfMonth()->toDateString();

        return view('reports.index', [
            'cards' => $this->reporting->dashboard($from, $to),
            'range' => $range,
            'from' => $from,
            'to' => $to,
            'period' => $range['period'],
            'groups' => $this->groupedCatalogue(),
        ]);
    }

    /** Individual report. */
    public function show(Request $request, string $report): View
    {
        $meta = self::REPORTS[$report] ?? null;

        if (! $meta) {
            abort(404);
        }

        $this->authorize($meta['ability'], $meta['model']);

        $range = $this->reporting->resolveRange($request->query());
        $filters = $this->filters($request, $range);

        $page = max(1, $request->integer('page', 1));
        $perPage = (int) config('reports.per_page', 15);

        $data = $this->resolveReport($report, $filters, $page, $perPage);

        return view('reports.show', [
            'report' => $report,
            'meta' => $meta,
            'title' => $meta['title'],
            'group' => $meta['group'],
            'data' => $data,
            'rows' => $data['rows'] ?? [],
            'columns' => $data['columns'] ?? [],
            'summary' => $data['summary'] ?? ($data['totals'] ?? []),
            'paginator' => $data['paginator'] ?? null,
            'range' => $range,
            'filters' => $filters,
            'extra' => $data,
            'categories' => $this->reporting->categories(),
            'products' => $this->reporting->products(),
            'customers' => $this->reporting->customers(),
            'suppliers' => $this->reporting->suppliers(),
            'parties' => $this->reporting->parties(),
            'brokers' => $this->reporting->brokers(),
            'accounts' => $this->reporting->accounts(),
            'paymentMethods' => $this->reporting->paymentMethods(),
            'exportUrl' => route('reports.export', array_merge(['report' => $report], $request->query())),
        ]);
    }

    /** CSV export (Excel-compatible). */
    public function export(Request $request, string $report): Response
    {
        $meta = self::REPORTS[$report] ?? null;

        if (! $meta) {
            abort(404);
        }

        $this->authorize($meta['ability'], $meta['model']);

        $range = $this->reporting->resolveRange($request->query());
        $filters = $this->filters($request, $range);

        $data = $this->resolveReport($report, $filters, 1, 100000);
        $columns = $data['columns'] ?? [];
        $rows = $data['all_rows'] ?? $data['rows'] ?? [];

        $filename = $report.'-'.now()->format('Ymd-His').'.csv';

        $csv = $this->toCsv($columns, $rows, $data['summary'] ?? []);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function pdf(Request $request, string $report): Response
    {
        $meta = self::REPORTS[$report] ?? null;

        if (! $meta) {
            abort(404);
        }

        $this->authorize($meta['ability'], $meta['model']);

        $range = $this->reporting->resolveRange($request->query());
        $filters = $this->filters($request, $range);

        $data = $this->resolveReport($report, $filters, 1, 100000);
        $columns = $data['columns'] ?? [];
        $rows = $data['all_rows'] ?? $data['rows'] ?? [];
        $summary = $data['summary'] ?? [];

        $filename = $report.'-'.now()->format('Ymd-His').'.pdf';

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.pdf', [
            'title' => $meta['title'] ?? ucfirst(str_replace('-', ' ', $report)),
            'columns' => $columns,
            'rows' => $rows,
            'summary' => $summary,
            'range' => $range,
        ])->setPaper('a4', 'landscape');

        return $pdf->download($filename);
    }

    /* ---------------------------------------------------------------------- */

    private function filters(Request $request, array $range): array
    {
        $from = $range['from'];
        $to = $range['to'];

        // validate explicit ints
        $partyId = $request->filled('party_id') ? $request->integer('party_id') : null;
        $brokerId = $request->filled('broker_id') ? $request->integer('broker_id') : null;
        $productId = $request->filled('product_id') ? $request->integer('product_id') : null;
        $categoryId = $request->filled('category_id') ? $request->integer('category_id') : null;
        $accountId = $request->filled('account_id') ? $request->integer('account_id') : null;

        $paymentStatus = $request->input('payment_status');
        $paymentStatus = in_array($paymentStatus, ReportingService::PAYMENT_STATUSES, true) ? $paymentStatus : null;

        $partyType = in_array($request->input('party_type'), ['customer', 'supplier', 'both'], true) ? $request->input('party_type') : null;

        return [
            'from' => $from,
            'to' => $to,
            'search' => trim((string) $request->input('search', '')),
            'party_id' => $partyId,
            'broker_id' => $brokerId,
            'product_id' => $productId,
            'category_id' => $categoryId,
            'account_id' => $accountId,
            'payment_status' => $paymentStatus,
            'party_type' => $partyType,
            'method' => trim((string) $request->input('method', '')),
            'type' => trim((string) $request->input('type', '')),
            'book' => trim((string) $request->input('book', '')),
        ];
    }

    private function resolveReport(string $report, array $f, int $page, int $perPage): array
    {
        if ($report === 'profit-and-loss') {
            return $this->profitAndLossReport($f);
        }

        return match ($report) {
            // Sales
            'sales-daily' => $this->reporting->salesDaily($f),
            'sales-monthly' => $this->reporting->salesMonthly($f),
            'sales-date-wise' => $this->reporting->salesDateWise($f, $page, $perPage),
            'sales-product-wise' => $this->reporting->salesProductWise($f),
            'sales-category-wise' => $this->reporting->salesCategoryWise($f),
            'sales-customer-wise' => $this->reporting->salesCustomerWise($f),
            'sales-invoice' => $this->reporting->salesInvoiceReport($f, $page, $perPage),
            'sales-payment-status' => $this->reporting->salesPaymentStatus($f, $page, $perPage),
            // Purchases
            'purchases-daily' => $this->reporting->purchasesDaily($f),
            'purchases-monthly' => $this->reporting->purchasesMonthly($f),
            'purchases-date-wise' => $this->reporting->purchasesDateWise($f, $page, $perPage),
            'purchases-product-wise' => $this->reporting->purchasesProductWise($f),
            'purchases-category-wise' => $this->reporting->purchasesCategoryWise($f),
            'purchases-supplier-wise' => $this->reporting->purchasesSupplierWise($f),
            'purchases-invoice' => $this->reporting->purchaseInvoiceReport($f, $page, $perPage),
            'purchases-payment-status' => $this->reporting->purchasesPaymentStatus($f, $page, $perPage),
            // Stock
            'stock-current' => $this->reporting->stockCurrent($f, $page, $perPage),
            'item-stock-summary' => $this->reporting->itemStockReport($f, $page, $perPage),
            'warehouse-stock' => $this->reporting->warehouseStockReport($f, $page, $perPage),
            'stock-valuation' => $this->reporting->stockValuation($f, $page, $perPage),
            'stock-in' => $this->reporting->stockIn($f, $page, $perPage),
            'stock-out' => $this->reporting->stockOut($f, $page, $perPage),
            'stock-movements' => $this->reporting->productMovements($f, $page, $perPage),
            'stock-low' => $this->reporting->stockLow($f, $page, $perPage),
            'stock-out-of-stock' => $this->reporting->outOfStock($f, $page, $perPage),
            'stock-category-wise' => $this->reporting->stockCategoryWise($f),
            'stock-cleaning' => $this->reporting->stockCleaningReport($f, $page, $perPage),
            'stock-packing' => $this->reporting->stockPackingReport($f, $page, $perPage),
            // Party
            'customer-ledger' => $this->partyReport($f, $page, $perPage, 'customer-ledger'),
            'supplier-ledger' => $this->partyReport($f, $page, $perPage, 'supplier-ledger'),
            'party-transactions' => $this->partyReport($f, $page, $perPage, 'party-transactions'),
            'customer-receivable' => $this->reporting->customerReceivables($f, $page, $perPage),
            'supplier-payable' => $this->reporting->supplierPayables($f, $page, $perPage),
            'party-outstanding' => $this->reporting->partyOutstandingReport($f, $page, $perPage),
            // Cash
            'cash-book' => $this->reporting->cashBook($f, $page, $perPage),
            'bank-book' => $this->reporting->bankBook($f, $page, $perPage),
            'payments-received' => $this->reporting->paymentsReceived($f, $page, $perPage),
            'payments-paid' => $this->reporting->paymentsPaid($f, $page, $perPage),
            'payment-method' => $this->reporting->paymentMethodReport($f),
            'account-wise-balance' => $this->reporting->accountWiseBalance(),
            'daily-cash-flow' => $this->reporting->dailyCashFlow($f),
            'payment-dues' => $this->reporting->paymentDuesReport($f, $page, $perPage),
            'cheque-report' => $this->reporting->chequeReport($f, $page, $perPage),
            'trial-balance' => $this->reporting->trialBalanceReport($f, $page, $perPage),
            // Operations
            'todo-tasks' => $this->reporting->todoTasksReport($f, $page, $perPage),
            // Brokers
            'broker-summary' => $this->reporting->brokerSummary($f, $page, $perPage),
            'broker-commissions' => $this->reporting->brokerCommissions($f, $page, $perPage),
            'broker-payments' => $this->reporting->brokerPayments($f, $page, $perPage),
            'broker-ledger' => $this->brokerLedgerReport($f, $page, $perPage),
            // P&L handled separately
            default => abort(404),
        };
    }

    private function brokerLedgerReport(array $f, int $page, int $perPage): array
    {
        $brokerId = $f['broker_id'] ?? null;

        if (! $brokerId) {
            return ['rows' => [], 'columns' => [], 'summary' => [], 'needs_broker' => true];
        }

        $broker = Broker::query()->findOrFail($brokerId);

        return $this->reporting->brokerLedgerReport($broker, $f, $page, $perPage);
    }

    private function profitAndLossReport(array $f): array
    {
        $pnl = $this->reporting->profitAndLoss(
            $f['from'] ?? now()->startOfMonth()->toDateString(),
            $f['to'] ?? now()->endOfMonth()->toDateString()
        );

        return ['rows' => collect(), 'columns' => [], 'summary' => $pnl, 'pnl' => $pnl];
    }

    private function partyReport(array $f, int $page, int $perPage, string $kind): array
    {
        $partyId = $f['party_id'] ?? null;

        if (! $partyId) {
            // No party selected -> empty, clearly marked.
            return ['rows' => [], 'columns' => [], 'summary' => [], 'needs_party' => true];
        }

        $party = Party::query()->findOrFail($partyId);

        $lf = ['from' => $f['from'], 'to' => $f['to'], 'search' => $f['search'], 'type' => $f['type'] ?: null];

        return match ($kind) {
            'customer-ledger' => $this->reporting->customerLedger($party, $lf, $page, $perPage),
            'supplier-ledger' => $this->reporting->supplierLedger($party, $lf, $page, $perPage),
            default => $this->reporting->partyTransactionHistory($party, $lf, $page, $perPage),
        };
    }

    private function groupedCatalogue(): array
    {
        $groups = [];
        foreach (self::REPORTS as $key => $meta) {
            $groups[$meta['group']][$key] = $meta;
        }
        return $groups;
    }

    private function toCsv(array $columns, $rows, array $summary): string
    {
        $stream = fopen('php://temp', 'r+');

        // UTF-8 BOM so Excel reads it correctly
        fwrite($stream, "\xEF\xBB\xBF");

        $headers = array_values($columns);
        fputcsv($stream, $headers);

        foreach ($rows as $row) {
            $row = is_object($row) ? (array) $row : $row;
            $line = [];
            foreach (array_keys($columns) as $col) {
                $value = $row[$col] ?? '';
                if (is_array($value) || is_object($value)) $value = json_encode($value);
                if ($value instanceof \Stringable) $value = (string) $value;
                $line[] = is_bool($value) ? ($value ? 'yes' : 'no') : $value;
            }
            fputcsv($stream, $line);
        }

        if ($summary !== []) {
            fputcsv($stream, []);
            fputcsv($stream, ['SUMMARY TOTALS']);
            foreach ($summary as $k => $v) {
                if (is_array($v) || is_object($v)) continue;
                fputcsv($stream, [Str::headline($k), is_bool($v) ? ($v ? 'yes' : 'no') : $v]);
            }
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }
}
