<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockCleaning;
use App\Models\StockMovement;
use App\Services\StockCleaningService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StockCleaningController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly StockCleaningService $cleanings)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('stockViewAny', Product::class);

        $search = trim((string) $request->input('search', ''));

        $batches = StockCleaning::query()
            ->with(['sourceProduct', 'cleanedProduct', 'byproductProduct', 'dalProduct', 'packedProduct', 'user'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where('batch_number', 'like', '%'.$search.'%')
                    ->orWhereHas('sourceProduct', fn ($q) => $q->where('product_name', 'like', '%'.$search.'%'))
                    ->orWhereHas('cleanedProduct', fn ($q) => $q->where('product_name', 'like', '%'.$search.'%'))
                    ->orWhereHas('byproductProduct', fn ($q) => $q->where('product_name', 'like', '%'.$search.'%'));
            })
            ->latest('cleaning_date')
            ->latest('id')
            ->paginate((int) config('stock.per_page', 15))
            ->withQueryString();

        $totals = [
            'batches' => StockCleaning::query()->count(),
            'raw_used' => (float) StockCleaning::query()->sum('input_quantity'),
            'cleaned_out' => (float) StockCleaning::query()->sum('cleaned_quantity'),
            'byproduct_out' => (float) StockCleaning::query()->sum('byproduct_quantity'),
            'wastage' => (float) StockCleaning::query()->sum('wastage_quantity'),
        ];

        return view('stock.cleanings.index', [
            'batches' => $batches,
            'totals' => $totals,
            'search' => $search,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('stockViewAny', Product::class);

        $products = Product::query()
            ->with(['stock', 'unit'])
            ->orderBy('product_name')
            ->get();

        $sourceId = $request->integer('source_product_id') ?: null;

        return view('stock.cleanings.create', [
            'cleaning' => new StockCleaning([
                'cleaning_date' => now()->toDateString(),
                'status' => StockCleaning::STATUS_PENDING,
                'packing_mode' => 'loose',
                'bag_weight' => 25,
            ]),
            'products' => $products,
            'selectedSourceId' => $sourceId,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('stockViewAny', Product::class);

        $validated = $this->validateBatch($request);
        $cleaning = $this->cleanings->saveBatch($validated, auth()->id());

        $message = $cleaning->isPending()
            ? 'Cleaning batch '.$cleaning->batch_number.' saved as Pending. You can edit and complete it later.'
            : 'Cleaning batch '.$cleaning->batch_number.' completed & closed. Stock updated.';

        return redirect()
            ->route('stock.cleanings.show', $cleaning)
            ->with('success', $message);
    }

    public function edit(Request $request, StockCleaning $cleaning): View|RedirectResponse
    {
        $this->authorize('stockViewAny', Product::class);

        if ($cleaning->isCompleted() && ! $request->user()?->isSuperAdmin()) {
            return redirect()
                ->route('stock.cleanings.show', $cleaning)
                ->with('error', 'Only Super Admin can edit a completed cleaning batch.');
        }

        $products = Product::query()
            ->with(['stock', 'unit'])
            ->orderBy('product_name')
            ->get();

        $cleaning->load('outputs.product.unit');

        return view('stock.cleanings.create', [
            'cleaning' => $cleaning,
            'products' => $products,
            'selectedSourceId' => $cleaning->source_product_id,
        ]);
    }

    public function update(Request $request, StockCleaning $cleaning): RedirectResponse
    {
        $this->authorize('stockViewAny', Product::class);

        $isSuperAdmin = (bool) $request->user()?->isSuperAdmin();
        if ($cleaning->isCompleted() && ! $isSuperAdmin) {
            return redirect()
                ->route('stock.cleanings.show', $cleaning)
                ->with('error', 'Only Super Admin can edit a completed cleaning batch.');
        }

        $validated = $this->validateBatch($request);
        $updated = $this->cleanings->saveBatch($validated, auth()->id(), $cleaning, $isSuperAdmin);

        $message = $updated->isPending()
            ? 'Pending batch '.$updated->batch_number.' updated.'
            : 'Cleaning batch '.$updated->batch_number.' completed & closed. Stock updated.';

        return redirect()
            ->route('stock.cleanings.show', $updated)
            ->with('success', $message);
    }

    private function validateBatch(Request $request): array
    {
        return $request->validate([
            'cleaning_date' => ['required', 'date'],
            'source_product_id' => ['required', 'integer', 'exists:products,id'],
            'input_quantity' => ['required', 'numeric', 'min:0.001'],
            'cleaned_product_id' => ['nullable', 'integer', 'exists:products,id'],
            'cleaned_quantity' => ['nullable', 'numeric', 'min:0'],
            'byproduct_product_id' => ['nullable', 'integer', 'exists:products,id'],
            'byproduct_quantity' => ['nullable', 'numeric', 'min:0'],
            'outputs' => ['nullable', 'array'],
            'outputs.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'outputs.*.output_type' => ['nullable', 'in:cleaned,byproduct,dal'],
            'outputs.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'has_milling' => ['nullable', 'boolean'],
            'milled_input_quantity' => ['nullable', 'numeric', 'min:0'],
            'dal_product_id' => ['nullable', 'integer', 'exists:products,id'],
            'dal_quantity' => ['nullable', 'numeric', 'min:0'],
            'dal_byproduct_product_id' => ['nullable', 'integer', 'exists:products,id'],
            'dal_byproduct_quantity' => ['nullable', 'numeric', 'min:0'],
            'packing_mode' => ['nullable', 'in:loose,bag,both'],
            'bag_weight' => ['nullable', 'numeric', 'min:0'],
            'bag_count' => ['nullable', 'integer', 'min:0'],
            'save_mode' => ['nullable', 'in:pending,complete'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    public function show(StockCleaning $cleaning): View
    {
        $this->authorize('stockViewAny', Product::class);

        $cleaning->load([
            'sourceProduct.unit',
            'cleanedProduct.unit',
            'byproductProduct.unit',
            'dalProduct.unit',
            'dalByproductProduct.unit',
            'packedProduct.unit',
            'outputs.product.unit',
            'user',
        ]);

        $movements = StockMovement::query()
            ->with('product')
            ->where('reference_type', 'stock_cleaning')
            ->where('reference_id', $cleaning->id)
            ->orderBy('id')
            ->get();

        return view('stock.cleanings.show', [
            'cleaning' => $cleaning,
            'movements' => $movements,
        ]);
    }
}
