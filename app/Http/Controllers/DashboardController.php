<?php

namespace App\Http\Controllers;

use App\Models\BrokerCommission;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Todo;
use App\Services\BrokerLedgerService;
use App\Services\CashAccountService;
use App\Services\LedgerService;
use App\Services\PaymentReminderService;
use App\Services\StockLedgerService;
use App\Services\StockValuationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly StockLedgerService $stock,
        private readonly StockValuationService $valuation,
        private readonly CashAccountService $cash,
        private readonly BrokerLedgerService $brokerLedger,
        private readonly PaymentReminderService $reminders,
    ) {
    }

    public function index(): View
    {
        // The base shell can be rendered before migrations are run (and some
        // tests exercise exactly that), so every figure is guarded by table
        // existence. When tables exist the numbers are always from the DB.
        $ledgerTotals = $this->has('parties', 'cash_accounts', 'sales', 'purchases')
            ? $this->ledger->totals()
            : ['receivables' => 0.0, 'payables' => 0.0];

        $salesTotal = $this->has('sales') ? (float) Sale::query()->where('status', 'confirmed')->sum('grand_total') : 0.0;
        $purchaseTotal = $this->has('purchases') ? (float) Purchase::query()->where('status', 'confirmed')->sum('grand_total') : 0.0;
        $stockValue = $this->has('products', 'purchase_items', 'purchases') ? $this->valuation->totalValue() : 0.0;

        $brokerPayables = $this->has('brokers', 'broker_commissions', 'broker_payments')
            ? $this->brokerLedger->totalOutstandingPayable()
            : 0.0;
        $monthCommissions = $this->has('broker_commissions')
            ? (float) BrokerCommission::query()->confirmed()
                ->whereDate('commission_date', '>=', now()->startOfMonth()->toDateString())
                ->sum('commission_amount')
            : 0.0;

        $kpis = [
            ['key' => 'sales', 'label' => 'Total Sales', 'value' => number_format($salesTotal, 2), 'note' => 'Confirmed invoices', 'status' => 'Live'],
            ['key' => 'purchases', 'label' => 'Total Purchases', 'value' => number_format($purchaseTotal, 2), 'note' => 'Confirmed supplier bills', 'status' => 'Live'],
            ['key' => 'customers', 'label' => 'Total Customers', 'value' => (string) ($this->has('parties') ? Party::query()->whereIn('party_type', ['customer', 'both'])->count() : 0), 'note' => 'Customer & both-type parties', 'status' => 'Live'],
            ['key' => 'suppliers', 'label' => 'Total Suppliers', 'value' => (string) ($this->has('parties') ? Party::query()->whereIn('party_type', ['supplier', 'both'])->count() : 0), 'note' => 'Supplier & both-type parties', 'status' => 'Live'],
            ['key' => 'products', 'label' => 'Total Products', 'value' => (string) ($this->has('products') ? Product::query()->count() : 0), 'note' => 'Catalogue items', 'status' => 'Live'],
            ['key' => 'stock_value', 'label' => 'Total Stock Value', 'value' => number_format($stockValue, 2), 'note' => 'Weighted average costing', 'status' => 'Live'],
            ['key' => 'receivables', 'label' => 'Total Debit (Dr)', 'value' => number_format((float) ($ledgerTotals['receivables'] ?? 0), 2), 'note' => 'Customer outstanding', 'status' => 'Live'],
            ['key' => 'payables', 'label' => 'Total Credit (Cr)', 'value' => number_format((float) ($ledgerTotals['payables'] ?? 0), 2), 'note' => 'Supplier outstanding', 'status' => 'Live'],
            ['key' => 'broker_payables', 'label' => 'Broker Payables', 'value' => number_format($brokerPayables, 2), 'note' => 'Month comm: '.number_format($monthCommissions, 2), 'status' => 'Live'],
        ];

        $stockCounts = $this->has('products', 'product_stocks')
            ? $this->stock->counts()
            : ['products' => 0, 'units' => 0, 'low' => 0, 'out' => 0];
        $alerts = $this->lowStockProducts();
        $recentSales = $this->has('sales') ? Sale::query()->with('party')->latest('sale_date')->latest('id')->limit(5)->get() : collect();
        $recentPurchases = $this->has('purchases') ? Purchase::query()->with('party')->latest('purchase_date')->latest('id')->limit(5)->get() : collect();
        $recentPayments = $this->recentPayments();
        $topProducts = $this->topProducts();

        return view('admin.dashboard', [
            'kpis' => $kpis,
            'chart' => ['daily' => $this->dailySeries(), 'monthly' => $this->monthlySeries()],
            'overview' => [
                'today_sales' => $this->saleSum('sale_date', now()->toDateString()),
                'month_sales' => $this->saleSum('sale_date', now()->startOfMonth()->toDateString(), '>='),
                'month_purchases' => $this->purchaseSum('purchase_date', now()->startOfMonth()->toDateString(), '>='),
                'today_in' => $this->has('purchases', 'purchase_items')
                    ? (float) DB::table('purchase_items')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                        ->where('purchases.status', 'confirmed')->whereDate('purchases.purchase_date', now()->toDateString())->sum('purchase_items.quantity')
                    : 0.0,
                'today_out' => $this->has('sales', 'sale_items')
                    ? (float) DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('sales.status', 'confirmed')->whereDate('sales.sale_date', now()->toDateString())->sum('sale_items.quantity')
                    : 0.0,
            ],
            'stockCounts' => $stockCounts,
            'alerts' => $alerts,
            'recentSales' => $recentSales,
            'recentPurchases' => $recentPurchases,
            'recentPayments' => $recentPayments,
            'topProducts' => $topProducts,
            'cash' => $this->has('cash_accounts') ? $this->cash->totals() : [],
            'paymentReminders' => $this->reminders->dueReminders(7, 8),
            'todos' => $this->has('todos')
                ? Todo::query()
                    ->pending()
                    ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('due_date')
                    ->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END")
                    ->latest('id')
                    ->limit(5)
                    ->get()
                : collect(),
            'todoPendingCount' => $this->has('todos') ? Todo::query()->pending()->count() : 0,
        ]);
    }

    private function has(string ...$tables): bool
    {
        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    private function saleSum(string $column, string $date, string $operator = '='): float
    {
        if (! $this->has('sales')) {
            return 0.0;
        }

        return (float) Sale::query()->where('status', 'confirmed')
            ->whereDate($column, $operator, $date)
            ->sum('grand_total');
    }

    private function purchaseSum(string $column, string $date, string $operator = '='): float
    {
        if (! $this->has('purchases')) {
            return 0.0;
        }

        return (float) Purchase::query()->where('status', 'confirmed')
            ->whereDate($column, $operator, $date)
            ->sum('grand_total');
    }

    private function dailySeries(): array
    {
        if (! $this->has('sales', 'purchases')) {
            return [];
        }

        $out = [];

        foreach (range(6, 0) as $daysAgo) {
            $date = now()->subDays($daysAgo);
            $iso = $date->toDateString();

            $out[] = [
                'key' => $iso,
                'label' => $date->format('d M'),
                'sales' => round($this->saleSum('sale_date', $iso), 2),
                'purchases' => round($this->purchaseSum('purchase_date', $iso), 2),
            ];
        }

        return $out;
    }

    private function monthlySeries(): array
    {
        if (! $this->has('sales', 'purchases')) {
            return [];
        }

        $out = [];

        foreach (range(5, 0) as $monthsAgo) {
            $date = now()->subMonths($monthsAgo);

            $sales = (float) Sale::query()->where('status', 'confirmed')
                ->whereYear('sale_date', $date->year)->whereMonth('sale_date', $date->month)->sum('grand_total');
            $purchases = (float) Purchase::query()->where('status', 'confirmed')
                ->whereYear('purchase_date', $date->year)->whereMonth('purchase_date', $date->month)->sum('grand_total');

            $out[] = [
                'key' => $date->format('Y-m'),
                'label' => $date->format('M Y'),
                'sales' => round($sales, 2),
                'purchases' => round($purchases, 2),
            ];
        }

        return $out;
    }

    private function lowStockProducts()
    {
        if (! $this->has('products', 'product_stocks')) {
            return collect();
        }

        return Product::query()->with(['stock', 'category', 'unit'])->get()
            ->filter(fn (Product $product) => $this->stock->status($product) !== StockLedgerService::STATUS_IN)
            ->sortBy(fn (Product $product) => (float) ($product->stock?->quantity ?? 0))
            ->take(6)
            ->map(fn (Product $product) => [
                'product' => $product,
                'quantity' => (float) ($product->stock?->quantity ?? 0),
                'status' => $this->stock->status($product),
            ])->values();
    }

    private function recentPayments()
    {
        if (! $this->has('sale_payments', 'purchase_payments')) {
            return collect();
        }

        $received = SalePayment::query()->with(['party', 'account'])->limit(6)->get()
            ->map(fn (SalePayment $payment) => [
                'number' => $payment->transaction_number,
                'party' => $payment->party?->party_name ?? '—',
                'amount' => (float) $payment->amount,
                'type' => 'Received',
                'sort' => ($payment->payment_date?->format('Y-m-d') ?? '').' '.$payment->id,
            ]);

        $paid = PurchasePayment::query()->with(['party', 'account'])->limit(6)->get()
            ->map(fn (PurchasePayment $payment) => [
                'number' => $payment->transaction_number,
                'party' => $payment->party?->party_name ?? '—',
                'amount' => (float) $payment->amount,
                'type' => 'Paid',
                'sort' => ($payment->payment_date?->format('Y-m-d') ?? '').' '.$payment->id,
            ]);

        return $received->concat($paid)->sortByDesc('sort')->take(6)->values();
    }

    private function topProducts()
    {
        if (! $this->has('sales', 'sale_items', 'products')) {
            return collect();
        }

        return DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.status', 'confirmed')
            ->select(
                'products.id as product_id',
                'products.product_name',
                'products.sku',
                DB::raw('SUM(sale_items.quantity) AS units_sold'),
                DB::raw('SUM(sale_items.total) AS revenue')
            )
            ->groupBy('products.id', 'products.product_name', 'products.sku')
            ->orderByDesc('units_sold')
            ->limit(5)
            ->get();
    }
}
