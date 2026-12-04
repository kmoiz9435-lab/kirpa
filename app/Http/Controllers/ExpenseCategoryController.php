<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Services\ExpenseService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ExpenseCategoryController extends Controller
{
    use AuthorizesRequests;

    public function index(): View
    {
        $this->authorize('viewAny', ExpenseCategory::class);
        return view('expenses.categories', ['categories' => ExpenseCategory::orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', ExpenseCategory::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:expense_categories,name'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        ExpenseCategory::create([
            'name' => $validated['name'],
            'slug' => $this->uniqueSlug($validated['name']),
            'description' => $validated['description'] ?? null,
            'status' => 'active',
        ]);

        return back()->with('success', 'Expense category created.');
    }

    public function update(Request $request, ExpenseCategory $category): RedirectResponse
    {
        $this->authorize('update', ExpenseCategory::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('expense_categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $category->update($validated);

        return back()->with('success', 'Expense category updated.');
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name); $slug = $base; $i = 1;
        while (ExpenseCategory::where('slug', $slug)->exists()) $slug = $base.'-'.$i++;
        return $slug;
    }
}
