<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WarehouseController extends Controller
{
    use AuthorizesRequests;

    public function index(): View
    {
        $this->authorize('stockViewAny', Product::class);

        $warehouses = Warehouse::query()
            ->withSum('stocks as total_quantity', 'quantity')
            ->withCount(['stocks as products_count' => fn ($q) => $q->where('quantity', '>', 0)])
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return view('warehouses.index', [
            'warehouses' => $warehouses,
        ]);
    }

    public function create(): View
    {
        $this->authorize('stockViewAny', Product::class);

        return view('warehouses.create', [
            'warehouse' => new Warehouse([
                'code' => Warehouse::generateCode(),
                'status' => Warehouse::STATUS_ACTIVE,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('stockViewAny', Product::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:40', 'unique:warehouses,code'],
            'location' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'status' => ['required', Rule::in([Warehouse::STATUS_ACTIVE, Warehouse::STATUS_INACTIVE])],
            'is_default' => ['nullable', 'boolean'],
        ]);

        if (! empty($validated['is_default'])) {
            Warehouse::query()->update(['is_default' => false]);
        }

        $warehouse = Warehouse::create([
            'name' => trim($validated['name']),
            'code' => strtoupper(trim($validated['code'])),
            'location' => isset($validated['location']) ? trim($validated['location']) : null,
            'phone' => isset($validated['phone']) ? trim($validated['phone']) : null,
            'status' => $validated['status'],
            'is_default' => ! empty($validated['is_default']),
        ]);

        return redirect()->route('warehouses.index')->with('success', 'Warehouse "'.$warehouse->name.'" created.');
    }

    public function show(Warehouse $warehouse): View
    {
        $this->authorize('stockViewAny', Product::class);

        $rawStocks = WarehouseStock::query()
            ->with(['product.unit', 'product.category', 'lot'])
            ->where('warehouse_id', $warehouse->id)
            ->where('quantity', '>', 0)
            ->get();

        $stocks = $rawStocks
            ->groupBy('product_id')
            ->map(function ($group) {
                $first = $group->first();
                $hasRealLots = $group->contains(fn ($ws) => $ws->lot !== null);
                $lots = $hasRealLots
                    ? $group->map(fn ($ws) => [
                        'lot_number' => $ws->lot ? $ws->lot->lot_number : 'Without Lot',
                        'quantity' => (float) $ws->quantity,
                    ])->values()->all()
                    : [];

                return [
                    'product_id' => $first->product_id,
                    'product' => $first->product,
                    'total_quantity' => (float) $group->sum('quantity'),
                    'lots' => $lots,
                ];
            })
            ->sortByDesc('total_quantity')
            ->values();

        return view('warehouses.show', [
            'warehouse' => $warehouse,
            'stocks' => $stocks,
        ]);
    }

    public function edit(Warehouse $warehouse): View
    {
        $this->authorize('stockViewAny', Product::class);

        return view('warehouses.edit', [
            'warehouse' => $warehouse,
        ]);
    }

    public function update(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $this->authorize('stockViewAny', Product::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:40', Rule::unique('warehouses', 'code')->ignore($warehouse->id)],
            'location' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'status' => ['required', Rule::in([Warehouse::STATUS_ACTIVE, Warehouse::STATUS_INACTIVE])],
            'is_default' => ['nullable', 'boolean'],
        ]);

        if (! empty($validated['is_default'])) {
            Warehouse::query()->where('id', '!=', $warehouse->id)->update(['is_default' => false]);
        }

        $warehouse->update([
            'name' => trim($validated['name']),
            'code' => strtoupper(trim($validated['code'])),
            'location' => isset($validated['location']) ? trim($validated['location']) : null,
            'phone' => isset($validated['phone']) ? trim($validated['phone']) : null,
            'status' => $validated['status'],
            'is_default' => ! empty($validated['is_default']),
        ]);

        return redirect()->route('warehouses.index')->with('success', 'Warehouse updated.');
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        $this->authorize('stockViewAny', Product::class);

        if ($warehouse->is_default) {
            return back()->with('error', 'Default warehouse cannot be deleted.');
        }

        $hasStock = $warehouse->stocks()->where('quantity', '>', 0)->exists();
        if ($hasStock) {
            return back()->with('error', 'Transfer all stock out of this warehouse before deleting it.');
        }

        if ($warehouse->outgoingTransfers()->exists() || $warehouse->incomingTransfers()->exists()) {
            return back()->with('error', 'Warehouse has transfer history and cannot be deleted.');
        }

        $warehouse->delete();

        return redirect()->route('warehouses.index')->with('success', 'Warehouse deleted.');
    }
}
