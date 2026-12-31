<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\WarehouseService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StockTransferController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly WarehouseService $warehouses)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('stockViewAny', Product::class);

        $search = trim((string) $request->input('search', ''));

        $transfers = StockTransfer::query()
            ->with(['fromWarehouse', 'toWarehouse', 'user'])
            ->withCount('items')
            ->withSum('items as total_quantity', 'quantity')
            ->when($search !== '', fn ($q) => $q->where('transfer_number', 'like', '%'.$search.'%'))
            ->latest('transfer_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('stock.transfers.index', [
            'transfers' => $transfers,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        $this->authorize('stockViewAny', Product::class);

        $warehouses = Warehouse::query()->active()->orderByDesc('is_default')->orderBy('name')->get();
        $products = Product::query()->with(['unit'])->orderBy('product_name')->get();

        // Map of [warehouse_id][product_id] => total quantity, and [warehouse_id][product_id] => list of lots
        $stockMap = [];
        $lotStockMap = [];
        $warehouseStocks = WarehouseStock::query()
            ->with('lot:id,lot_number')
            ->where('quantity', '>', 0)
            ->get(['warehouse_id', 'product_id', 'lot_id', 'quantity']);

        foreach ($warehouseStocks as $ws) {
            $stockMap[$ws->warehouse_id][$ws->product_id] = ($stockMap[$ws->warehouse_id][$ws->product_id] ?? 0) + (float) $ws->quantity;
            $lotStockMap[$ws->warehouse_id][$ws->product_id][] = [
                'lot_id' => $ws->lot_id,
                'lot_number' => $ws->lot?->lot_number ?? 'No Lot',
                'quantity' => (float) $ws->quantity,
            ];
        }

        return view('stock.transfers.create', [
            'warehouses' => $warehouses,
            'products' => $products,
            'stockMap' => $stockMap,
            'lotStockMap' => $lotStockMap,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('stockViewAny', Product::class);

        $validated = $request->validate([
            'transfer_date' => ['required', 'date'],
            'from_warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'to_warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.lot_id' => ['nullable', 'integer', 'exists:product_lots,id'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
        ]);

        $transfer = $this->warehouses->transfer($validated, auth()->id());

        return redirect()
            ->route('stock.transfers.show', $transfer)
            ->with('success', 'Stock transfer '.$transfer->transfer_number.' completed.');
    }

    public function show(StockTransfer $transfer): View
    {
        $this->authorize('stockViewAny', Product::class);

        $transfer->load(['fromWarehouse', 'toWarehouse', 'items.product.unit', 'user']);

        return view('stock.transfers.show', [
            'transfer' => $transfer,
        ]);
    }
}
