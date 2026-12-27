<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStockAdjustmentRequest;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\Warehouse;
use App\Services\StockService;
use App\Services\StockAdjustmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockAdjustmentController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly StockService $stock,
        private readonly StockAdjustmentService $adjustments,
    ) {
    }

    public function index(Request $request): View
    {
        $this->authorize('stockViewAny', Product::class);

        $search = trim((string) $request->input('search', ''));
        $type = in_array($request->input('adjustment_type'), ['increase', 'decrease'], true)
            ? $request->input('adjustment_type')
            : null;

        $adjustments = StockAdjustment::query()
            ->with(['product', 'user'])
            ->when($search, fn ($query) => $query->whereHas('product', fn ($q) => $q
                ->where('product_name', 'like', '%'.$search.'%')
                ->orWhere('sku', 'like', '%'.$search.'%')))
            ->when($type, fn ($query) => $query->where('adjustment_type', $type))
            ->latest('adjustment_date')
            ->latest('id')
            ->paginate((int) config('stock.per_page', 15))
            ->withQueryString();

        return view('stock.adjustments.index', [
            'adjustments' => $adjustments,
            'search' => $search,
            'type' => $type,
            'hasFilters' => $search !== '' || $type !== null,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('stockViewAny', Product::class);

        $productId = $request->integer('product_id') ?: null;
        $product = $productId ? Product::query()->with('stock')->find($productId) : null;

        return view('stock.adjustments.create', [
            'products' => Product::query()->with(['stock', 'warehouseStocks'])->orderBy('product_name')->get(['id', 'product_name', 'sku']),
            'warehouses' => Warehouse::query()->where('status', Warehouse::STATUS_ACTIVE)->orderBy('name')->get(['id', 'name', 'code']),
            'product' => $product,
            'currentQuantity' => $product ? $this->stock->quantity($product->id) : null,
        ]);
    }

    public function store(StoreStockAdjustmentRequest $request): RedirectResponse
    {
        $product = Product::query()->findOrFail($request->integer('product_id'));
        $this->authorize('adjust', $product);

        $validated = $request->validated();

        $adjustment = DB::transaction(function () use ($validated, $request) {
            $previous = $this->stock->quantity((int) $validated['product_id']);

            $adjustment = StockAdjustment::create(array_merge($validated, [
                'previous_quantity' => round($previous, 3),
                'new_quantity' => round($previous, 3),
                'user_id' => $request->user()?->id,
            ]));

            return $this->adjustments->apply($adjustment, $request->user()?->id);
        });

        return redirect()->route('stock.adjustments.show', $adjustment)
            ->with('success', 'Stock adjustment was recorded successfully.');
    }

    public function show(StockAdjustment $adjustment): View
    {
        $this->authorize('stockViewAny', Product::class);

        return view('stock.adjustments.show', [
            'adjustment' => $adjustment->load(['product', 'user']),
        ]);
    }
}
