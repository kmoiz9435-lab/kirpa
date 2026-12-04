<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\ExpenseService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly ExpenseService $expenses)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Expense::class);

        $search = trim((string) $request->input('search', ''));
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');
        $categoryId = $request->integer('expense_category_id') ?: null;
        $status = in_array($request->input('status'), ['active', 'cancelled'], true) ? $request->input('status') : null;
        $method = in_array($request->input('payment_method'), ['cash', 'bank'], true) ? $request->input('payment_method') : null;

        // validate date range
        if ($from && $to && $from > $to) {
            throw \Illuminate\Validation\ValidationException::withMessages(['from' => 'Start date cannot be after end date.']);
        }

        $expenses = Expense::query()->with(['category', 'account', 'creator'])
            ->when($search !== '', function ($q) use ($search) {
                $s = "%{$search}%";
                $q->where(fn ($w) => $w->where('title', 'like', $s)->orWhere('expense_number', 'like', $s)->orWhere('reference_number', 'like', $s)->orWhere('description', 'like', $s));
            })
            ->when($from, fn ($q) => $q->whereDate('expense_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('expense_date', '<=', $to))
            ->when($categoryId, fn ($q) => $q->where('expense_category_id', $categoryId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($method, fn ($q) => $q->where('payment_method', $method))
            ->orderByDesc('expense_date')->orderByDesc('id')
            ->paginate((int) config('expenses.per_page', 15))->withQueryString();

        return view('expenses.index', [
            'expenses' => $expenses,
            'categories' => ExpenseCategory::orderBy('name')->get(),
            'search' => $search, 'from' => $from, 'to' => $to, 'categoryId' => $categoryId, 'status' => $status, 'method' => $method,
            'totalAmount' => (float) $expenses->sum(fn ($e) => (float) $e->amount),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Expense::class);

        return view('expenses.create', [
            'expense' => new Expense(['payment_method' => 'cash', 'expense_date' => now()->toDateString(), 'status' => 'active']),
            'categories' => ExpenseCategory::where('status', 'active')->orderBy('name')->get(),
            'accounts' => CashAccount::where('status', 'active')->orderBy('account_name')->get(),
            'suggestedNumber' => $this->expenses->nextNumber(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Expense::class);

        $validated = $this->validated($request);
        $validated['attachment_path'] = $this->storeAttachment($request);

        $expense = $this->expenses->create($validated, $request->user()?->id);

        return redirect()->route('expenses.show', $expense)->with('success', 'Expense '.$expense->expense_number.' recorded.');
    }

    public function show(Expense $expense): View
    {
        $this->authorize('view', $expense);

        return view('expenses.show', ['expense' => $expense->load(['category', 'account', 'creator', 'auditLogs.user', 'journalEntry.lines.account'])]);
    }

    public function edit(Expense $expense): View
    {
        $this->authorize('update', $expense);

        return view('expenses.edit', [
            'expense' => $expense,
            'categories' => ExpenseCategory::where('status', 'active')->orderBy('name')->get(),
            'accounts' => CashAccount::where('status', 'active')->orderBy('account_name')->get(),
        ]);
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $this->authorize('update', $expense);

        $validated = $this->validated($request, editing: true);
        $attachment = $this->storeAttachment($request);
        if ($attachment) $validated['attachment_path'] = $attachment;

        $this->expenses->update($expense, $validated, $request->user()?->id);

        return redirect()->route('expenses.show', $expense)->with('success', 'Expense updated; accounting reversed & reposted.');
    }

    public function cancel(Request $request, Expense $expense): RedirectResponse
    {
        $this->authorize('cancel', $expense);

        $this->expenses->cancel($expense, $request->user()?->id);

        return back()->with('success', 'Expense '.$expense->expense_number.' cancelled; accounting effects reversed.');
    }

    public function print(Expense $expense): View
    {
        $this->authorize('view', $expense);

        return view('expenses.print', ['expense' => $expense->load(['category', 'account', 'creator'])]);
    }

    /** @return array{...} */
    private function validated(Request $request, bool $editing = false): array
    {
        return $request->validate([
            'expense_date' => ['required', 'date'],
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')],
            'title' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['required', Rule::in(['cash', 'bank'])],
            'account_id' => ['required', 'integer', Rule::exists('cash_accounts', 'id')],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ]);
    }

    private function storeAttachment(Request $request): ?string
    {
        if (! $request->hasFile('attachment')) return null;
        $disk = config('products.image_disk', 'public');
        return $request->file('attachment')->store('expenses', $disk);
    }
}
