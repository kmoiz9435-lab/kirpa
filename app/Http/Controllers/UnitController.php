<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUnitRequest;
use App\Http\Requests\UpdateUnitRequest;
use App\Models\Unit;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UnitController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Unit::class);

        $search = trim((string) $request->input('search', ''));
        $status = in_array($request->input('status'), [Unit::STATUS_ACTIVE, Unit::STATUS_INACTIVE], true)
            ? $request->input('status')
            : null;

        $units = Unit::query()
            ->withCount('products')
            ->search($search)
            ->ofStatus($status)
            ->latest()
            ->paginate((int) config('taxonomy.per_page', 15))
            ->withQueryString();

        return view('units.index', [
            'units' => $units,
            'search' => $search,
            'status' => $status,
            'hasFilters' => $search !== '' || $status !== null,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Unit::class);

        return view('units.create', ['unit' => new Unit(['status' => Unit::STATUS_ACTIVE])]);
    }

    public function store(StoreUnitRequest $request): RedirectResponse
    {
        $this->authorize('create', Unit::class);

        $unit = Unit::create($request->validated());

        return redirect()->route('units.index')
            ->with('success', 'Unit "'.$unit->unit_name.'" was created successfully.');
    }

    public function show(Unit $unit): View
    {
        $this->authorize('view', $unit);

        $products = $unit->products()
            ->with(['category', 'unit', 'stock'])
            ->latest()
            ->paginate((int) config('taxonomy.per_page', 15))
            ->withQueryString();

        return view('units.show', [
            'unit' => $unit,
            'products' => $products,
        ]);
    }

    public function edit(Unit $unit): View
    {
        $this->authorize('view', $unit);

        return view('units.edit', ['unit' => $unit]);
    }

    public function update(UpdateUnitRequest $request, Unit $unit): RedirectResponse
    {
        $this->authorize('update', $unit);

        $unit->update($request->validated());

        return redirect()->route('units.index')
            ->with('success', 'Unit "'.$unit->unit_name.'" was updated successfully.');
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        $this->authorize('delete', $unit);

        $productCount = $unit->products()->count();

        if ($productCount > 0) {
            return redirect()->route('units.index')->with(
                'error',
                'This unit cannot be deleted because '.$productCount.' product(s) are assigned to it.'
            );
        }

        DB::transaction(fn () => $unit->delete());

        return redirect()->route('units.index')
            ->with('success', 'Unit was deleted successfully.');
    }
}
