<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\WarehouseService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OpeningStockController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly WarehouseService $warehouses)
    {
    }

    public function index(): View
    {
        $this->authorize('stockViewAny', Product::class);

        $defaultWarehouse = $this->warehouses->defaultWarehouse();
        $warehouses = Warehouse::query()->active()->orderByDesc('is_default')->orderBy('name')->get();
        $products = Product::query()->with(['stock', 'unit', 'category'])->orderBy('product_name')->get();

        $recentOpenings = StockMovement::query()
            ->with(['product.unit', 'user', 'lot'])
            ->where('type', StockMovement::TYPE_OPENING)
            ->where('quantity', '>', 0)
            ->latest('id')
            ->limit(25)
            ->get();

        return view('stock.opening.index', [
            'warehouses' => $warehouses,
            'defaultWarehouse' => $defaultWarehouse,
            'products' => $products,
            'recentOpenings' => $recentOpenings,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('stockViewAny', Product::class);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.lot_number' => ['nullable', 'string', 'max:80'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.purchase_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
        ]);

        $count = $this->warehouses->recordOpeningBatch(
            (int) $validated['warehouse_id'],
            $validated['items'],
            $validated['note'] ?? null,
            auth()->id()
        );

        return redirect()
            ->route('stock.opening.index')
            ->with('success', $count.' product(s) opening stock saved successfully.');
    }
}
