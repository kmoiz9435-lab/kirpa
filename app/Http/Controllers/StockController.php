<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Services\StockLedgerService;
use App\Services\StockValuationService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

class StockController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly StockLedgerService $ledger,
        private readonly StockValuationService $valuation,
    ) {
    }

    public function dashboard(): View
    {
        $this->authorize('stockViewAny', Product::class);

        $counts = $this->ledger->counts();
        $today = $this->ledger->todayTotals();

        $alerts = Product::query()->with(['stock', 'category', 'unit'])->get()
            ->filter(fn (Product $product) => $this->ledger->status($product) !== StockLedgerService::STATUS_IN);

        $recentMovements = StockMovement::query()
            ->with('product')
            ->latest('occurred_at')
            ->latest('id')
            ->limit(10)
            ->get();

        return view('stock.dashboard', [
            'cards' => [
                'products' => $counts['products'],
                'units' => $counts['units'],
                'value' => $this->valuation->totalValue(),
                'low' => $counts['low'],
                'out' => $counts['out'],
                'in' => number_format($today['in'], 3),
                'out_today' => number_format($today['out'], 3),
            ],
            'alerts' => $alerts->take(10),
            'recentMovements' => $recentMovements,
            'labels' => $this->ledger->labels(),
        ]);
    }

    public function current(Request $request): View
    {
        $this->authorize('stockViewAny', Product::class);

        $search = trim((string) $request->input('search', ''));
        $categoryId = $request->integer('category_id') ?: null;
        $status = in_array($request->input('status'), [
            StockLedgerService::STATUS_IN, StockLedgerService::STATUS_LOW, StockLedgerService::STATUS_OUT,
        ], true) ? $request->input('status') : null;

        $products = Product::query()
            ->with(['category', 'unit', 'stock'])
            ->search($search)
            ->when($categoryId, fn ($query) => $query->where('category_id', $categoryId))
            ->when($status === StockLedgerService::STATUS_OUT, fn ($query) => $query->whereHas('stock',
                fn ($q) => $q->where('quantity', '<=', 0)))
            ->when($status === StockLedgerService::STATUS_LOW, fn ($query) => $query->whereHas('stock',
                fn ($q) => $q->where('quantity', '>', 0)->whereColumn('quantity', '<=', 'products.minimum_stock')))
            ->when($status === StockLedgerService::STATUS_IN, fn ($query) => $query->whereHas('stock',
                fn ($q) => $q->whereColumn('quantity', '>', 'products.minimum_stock')))
            ->orderBy('product_name')
            ->paginate((int) config('stock.per_page', 15))
            ->withQueryString()
            ->through(function (Product $product) {
                $quantity = $this->ledger->quantity($product);

                return [
                    'product' => $product,
                    'quantity' => $quantity,
                    'status' => $this->ledger->status($product),
                    'average' => $this->valuation->averageCost($product),
                    'value' => $this->valuation->stockValue($product, $quantity),
                ];
            });

        return view('stock.current', [
            'products' => $products,
            'categories' => Category::query()->orderBy('category_name')->get(['id', 'category_name']),
            'search' => $search,
            'categoryId' => $categoryId,
            'status' => $status,
            'hasFilters' => $search !== '' || $categoryId !== null || $status !== null,
        ]);
    }

    public function movements(Request $request): View
    {
        $this->authorize('stockViewAny', Product::class);

        $productId = $request->integer('product_id') ?: null;
        $type = trim((string) $request->input('type', ''));
        $direction = in_array($request->input('direction'), ['in', 'out'], true) ? $request->input('direction') : null;
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');

        $movements = StockMovement::query()
            ->with(['product', 'user'])
            ->when($productId, fn ($query) => $query->where('product_id', $productId))
            ->when($type !== '', function ($query) use ($type) {
                if (str_contains($type, 'reversal')) {
                    $query->where('reference_type', $type);
                } elseif ($type === 'adjustment_increase') {
                    $query->where('type', 'adjustment')->where('quantity', '>', 0);
                } elseif ($type === 'adjustment_decrease') {
                    $query->where('type', 'adjustment')->where('quantity', '<', 0);
                } else {
                    $query->where('type', $type)->whereNull('reference_type');
                }
            })
            ->when($direction === 'in', fn ($query) => $query->where('quantity', '>', 0))
            ->when($direction === 'out', fn ($query) => $query->where('quantity', '<', 0))
            ->when($from, fn ($query) => $query->whereDate('occurred_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('occurred_at', '<=', $to))
            ->latest('occurred_at')
            ->latest('id')
            ->paginate((int) config('stock.movements_per_page', 20))
            ->withQueryString()
            ->through(fn (StockMovement $movement) => [
                'movement' => $movement,
                'label' => $this->ledger->label($movement),
                'direction' => $this->ledger->isIn($movement) ? 'in' : 'out',
            ]);

        return view('stock.movements', [
            'movements' => $movements,
            'products' => Product::query()->orderBy('product_name')->get(['id', 'product_name', 'sku']),
            'types' => $this->ledger->labels(),
            'productId' => $productId,
            'type' => $type,
            'direction' => $direction,
            'from' => $from,
            'to' => $to,
            'hasFilters' => $productId || $type !== '' || $direction || $from || $to,
        ]);
    }

    public function valuation(): View
    {
        $this->authorize('stockViewAny', Product::class);

        $products = Product::query()
            ->with(['category', 'unit', 'stock'])
            ->orderBy('product_name')
            ->paginate((int) config('stock.per_page', 15))
            ->through(function (Product $product) {
                $quantity = $this->ledger->quantity($product);
                $average = $this->valuation->averageCost($product);

                return [
                    'product' => $product,
                    'quantity' => $quantity,
                    'average' => $average,
                    'value' => round($quantity * $average, 2),
                ];
            });

        return view('stock.valuation', [
            'products' => $products,
            'totalValue' => $this->valuation->totalValue(),
        ]);
    }

    public function product(Product $product): View
    {
        $this->authorize('stockView', $product);

        $product->load(['category', 'unit', 'stock']);
        $quantity = $this->ledger->quantity($product);

        return view('stock.product', [
            'product' => $product,
            'quantity' => $quantity,
            'status' => $this->ledger->status($product),
            'average' => $this->valuation->averageCost($product),
            'value' => $this->valuation->stockValue($product, $quantity),
            'reconciliation' => $this->ledger->reconciliation($product->id)->first(),
            'movements' => StockMovement::query()->with('user')
                ->where('product_id', $product->id)
                ->latest('occurred_at')->latest('id')->limit(15)->get(),
            'adjustments' => StockAdjustment::query()->with('user')
                ->where('product_id', $product->id)
                ->latest()->limit(10)->get(),
            'labels' => $this->ledger->labels(),
        ]);
    }
}
