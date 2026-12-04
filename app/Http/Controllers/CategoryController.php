<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Models\Category;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CategoryController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Category::class);

        $search = trim((string) $request->input('search', ''));
        $status = in_array($request->input('status'), [Category::STATUS_ACTIVE, Category::STATUS_INACTIVE], true)
            ? $request->input('status')
            : null;

        $categories = Category::query()
            ->withCount('products')
            ->search($search)
            ->ofStatus($status)
            ->latest()
            ->paginate((int) config('taxonomy.per_page', 15))
            ->withQueryString();

        return view('categories.index', [
            'categories' => $categories,
            'search' => $search,
            'status' => $status,
            'hasFilters' => $search !== '' || $status !== null,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Category::class);

        return view('categories.create', [
            'category' => new Category(['status' => Category::STATUS_ACTIVE]),
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $this->authorize('create', Category::class);

        $category = Category::create($request->validated());

        return redirect()->route('categories.index')
            ->with('success', 'Category "'.$category->category_name.'" was created successfully.');
    }

    public function show(Category $category): View
    {
        $this->authorize('view', $category);

        $products = $category->products()
            ->with(['category', 'unit', 'stock'])
            ->latest()
            ->paginate((int) config('taxonomy.per_page', 15))
            ->withQueryString();

        return view('categories.show', [
            'category' => $category,
            'products' => $products,
        ]);
    }

    public function edit(Category $category): View
    {
        $this->authorize('view', $category);

        return view('categories.edit', ['category' => $category]);
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $this->authorize('update', $category);

        $category->update($request->validated());

        return redirect()->route('categories.index')
            ->with('success', 'Category "'.$category->category_name.'" was updated successfully.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        $this->authorize('delete', $category);

        $productCount = $category->products()->count();

        if ($productCount > 0) {
            return redirect()->route('categories.index')->with(
                'error',
                'This category cannot be deleted because '.$productCount.' product(s) are assigned to it.'
            );
        }

        DB::transaction(fn () => $category->delete());

        return redirect()->route('categories.index')
            ->with('success', 'Category was deleted successfully.');
    }
}
