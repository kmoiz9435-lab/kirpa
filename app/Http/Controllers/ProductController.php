<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\Unit;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProductController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Product::class);

        $search = trim((string) $request->input('search', ''));
        $categoryId = $request->integer('category_id') ?: null;
        $status = in_array($request->input('status'), [Product::STATUS_ACTIVE, Product::STATUS_INACTIVE], true)
            ? $request->input('status')
            : null;

        $products = Product::query()
            ->with(['category', 'unit', 'stock'])
            ->search($search)
            ->ofCategory($categoryId)
            ->ofStatus($status)
            ->latest()
            ->paginate((int) config('products.per_page', 15))
            ->withQueryString();

        return view('products.index', [
            'products' => $products,
            'categories' => $this->allCategories(),
            'units' => $this->allUnits(),
            'search' => $search,
            'categoryId' => $categoryId,
            'status' => $status,
            'hasFilters' => $search !== '' || $categoryId !== null || $status !== null,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Product::class);

        $units = $this->unitOptions();
        $defaultKgUnit = $units->first(function (Unit $unit) {
            return strcasecmp((string) $unit->short_name, 'KG') === 0
                || strcasecmp((string) $unit->unit_name, 'Kilogram') === 0;
        });

        return view('products.create', [
            'product' => new Product([
                'status' => Product::STATUS_ACTIVE,
                'unit_id' => $defaultKgUnit?->id,
            ]),
            'categories' => $this->categoryOptions(),
            'units' => $units,
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $this->authorize('create', Product::class);

        $validated = $request->validated();
        $imagePath = $this->storeImage($request);
        $userId = $request->user()?->id;

        try {
            $product = DB::transaction(function () use ($validated, $imagePath, $userId) {
                $product = Product::create([
                    'product_name' => $validated['product_name'],
                    'sku' => Product::generateItemCode(),
                    'barcode' => $validated['barcode'] ?? null,
                    'category_id' => $validated['category_id'],
                    'unit_id' => $validated['unit_id'],
                    'purchase_price' => $validated['purchase_price'],
                    'sale_price' => $validated['sale_price'],
                    'opening_stock' => $validated['opening_stock'] ?? 0,
                    'minimum_stock' => $validated['minimum_stock'] ?? 0,
                    'description' => $validated['description'] ?? null,
                    'product_image' => $imagePath,
                    'status' => $validated['status'],
                ]);

                $openingStock = (float) ($validated['opening_stock'] ?? 0);

                // Quantity is kept in its own table, never inside product info.
                ProductStock::create([
                    'product_id' => $product->id,
                    'quantity' => $openingStock,
                ]);

                // One real ledger entry documents where the opening quantity
                // came from. No synthetic purchases or sales are invented.
                StockMovement::create([
                    'product_id' => $product->id,
                    'type' => StockMovement::TYPE_OPENING,
                    'quantity' => $openingStock,
                    'balance_after' => $openingStock,
                    'note' => 'Opening stock recorded at product creation',
                    'user_id' => $userId,
                    'occurred_at' => now(),
                ]);

                return $product;
            });
        } catch (Throwable $exception) {
            $this->deleteImage($imagePath);

            throw $exception;
        }

        return redirect()->route('products.index')
            ->with('success', 'Product "'.$product->product_name.'" was created successfully.');
    }

    public function edit(Product $product): View
    {
        $this->authorize('view', $product);

        return view('products.edit', [
            'product' => $product->load('stock'),
            'categories' => $this->categoryOptions($product),
            'units' => $this->unitOptions($product),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $this->authorize('update', $product);

        $validated = $request->validated();

        // Defensive: even if a client submits these fields they are ignored.
        unset($validated['opening_stock'], $validated['sku'], $validated['barcode']);

        $oldImage = $product->product_image;
        $newImage = null;
        $removeImage = $request->boolean('remove_image');

        if ($removeImage) {
            $validated['product_image'] = null;
        } elseif ($request->hasFile('product_image')) {
            $newImage = $this->storeImage($request);
            $validated['product_image'] = $newImage;
        }

        try {
            // Editing catalogue information must not touch product_stocks or
            // the stock_movements ledger.
            DB::transaction(fn () => $product->update($validated));
        } catch (Throwable $exception) {
            $this->deleteImage($newImage);

            throw $exception;
        }

        if ($newImage && $oldImage && $newImage !== $oldImage) {
            $this->deleteImage($oldImage);
        } elseif ($removeImage) {
            $this->deleteImage($oldImage);
        }

        return redirect()->route('products.index')
            ->with('success', 'Product "'.$product->product_name.'" was updated successfully.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->authorize('delete', $product);

        if ($product->hasTransactions()) {
            return redirect()->route('products.index')->with(
                'error',
                'This product cannot be deleted because it already has sales or purchase transactions.'
            );
        }

        $imagePath = $product->product_image;

        DB::transaction(function () use ($product) {
            // product_stocks and stock_movements cascade with the product.
            $product->delete();
        });

        $this->deleteImage($imagePath);

        return redirect()->route('products.index')
            ->with('success', 'Product was deleted successfully.');
    }

    /**
     * New products may only use active categories. While editing, the current
     * assignment stays available even if it was deactivated later, so saving
     * an unrelated field does not silently break the existing product record.
     */
    private function categoryOptions(?Product $product = null)
    {
        return Category::query()
            ->when($product, function ($query) use ($product) {
                $query->where(function ($builder) use ($product) {
                    $builder->where('status', Category::STATUS_ACTIVE)
                        ->orWhere('id', $product->category_id);
                });
            }, fn ($query) => $query->where('status', Category::STATUS_ACTIVE))
            ->orderBy('category_name')
            ->get(['id', 'category_name', 'category_code', 'status']);
    }

    private function unitOptions(?Product $product = null)
    {
        return Unit::query()
            ->when($product, function ($query) use ($product) {
                $query->where(function ($builder) use ($product) {
                    $builder->where('status', Unit::STATUS_ACTIVE)
                        ->orWhere('id', $product->unit_id);
                });
            }, fn ($query) => $query->where('status', Unit::STATUS_ACTIVE))
            ->orderBy('unit_name')
            ->get(['id', 'unit_name', 'short_name', 'status']);
    }

    private function allCategories()
    {
        return Category::query()->orderBy('category_name')->get(['id', 'category_name']);
    }

    private function allUnits()
    {
        return Unit::query()->orderBy('unit_name')->get(['id', 'unit_name', 'short_name']);
    }

    private function storeImage(Request $request): ?string
    {
        if (! $request->hasFile('product_image')) {
            return null;
        }

        return $request->file('product_image')->store('products', config('products.image_disk', 'public'));
    }

    private function deleteImage(?string $path): void
    {
        if ($path) {
            Storage::disk(config('products.image_disk', 'public'))->delete($path);
        }
    }
}
