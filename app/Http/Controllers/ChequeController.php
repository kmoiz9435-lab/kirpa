<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\Cheque;
use App\Models\Party;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ChequeController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', CashAccount::class);

        $search = trim((string) $request->input('search', ''));
        $type = in_array($request->input('type'), ['received', 'issued'], true) ? $request->input('type') : null;
        $status = in_array($request->input('status'), ['pending', 'deposited', 'cleared', 'bounced', 'cancelled'], true)
            ? $request->input('status')
            : null;

        $cheques = Cheque::query()
            ->with(['party', 'cashAccount'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where('cheque_number', 'like', '%'.$search.'%')
                    ->orWhere('bank_name', 'like', '%'.$search.'%')
                    ->orWhereHas('party', fn ($pq) => $pq->where('party_name', 'like', '%'.$search.'%'));
            })
            ->when($type, fn ($q) => $q->where('cheque_type', $type))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE WHEN status IN ('pending','deposited') THEN 0 ELSE 1 END")
            ->orderBy('cheque_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $totals = [
            'pending_received' => (float) Cheque::query()->where('cheque_type', 'received')->whereIn('status', ['pending', 'deposited'])->sum('amount'),
            'pending_issued' => (float) Cheque::query()->where('cheque_type', 'issued')->whereIn('status', ['pending', 'deposited'])->sum('amount'),
            'cleared_total' => (float) Cheque::query()->where('status', 'cleared')->sum('amount'),
            'bounced_count' => Cheque::query()->where('status', 'bounced')->count(),
        ];

        return view('cheques.index', [
            'cheques' => $cheques,
            'totals' => $totals,
            'search' => $search,
            'type' => $type,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', CashAccount::class);

        return view('cheques.create', [
            'parties' => Party::query()->where('status', Party::STATUS_ACTIVE)->orderBy('party_name')->get(),
            'accounts' => CashAccount::query()->where('status', 'active')->orderBy('account_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', CashAccount::class);

        $validated = $request->validate([
            'cheque_number' => ['required', 'string', 'max:60'],
            'cheque_type' => ['required', 'in:received,issued'],
            'party_id' => ['required', 'integer', 'exists:parties,id'],
            'cash_account_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'issue_date' => ['required', 'date'],
            'cheque_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        Cheque::create([
            'cheque_number' => trim($validated['cheque_number']),
            'cheque_type' => $validated['cheque_type'],
            'party_id' => $validated['party_id'],
            'cash_account_id' => $validated['cash_account_id'] ?? null,
            'bank_name' => isset($validated['bank_name']) ? trim($validated['bank_name']) : null,
            'issue_date' => $validated['issue_date'],
            'cheque_date' => $validated['cheque_date'],
            'amount' => round((float) $validated['amount'], 2),
            'status' => Cheque::STATUS_PENDING,
            'notes' => $validated['notes'] ?? null,
            'user_id' => $request->user()?->id,
        ]);

        return redirect()->route('cheques.index')->with('success', 'Cheque #'.trim($validated['cheque_number']).' recorded.');
    }

    public function updateStatus(Request $request, Cheque $cheque): RedirectResponse
    {
        $this->authorize('create', CashAccount::class);

        $validated = $request->validate([
            'status' => ['required', 'in:deposited,cleared,bounced,cancelled'],
            'bounced_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $newStatus = $validated['status'];

        $cheque->update([
            'status' => $newStatus,
            'cleared_at' => $newStatus === Cheque::STATUS_CLEARED ? now() : $cheque->cleared_at,
            'bounced_reason' => $newStatus === Cheque::STATUS_BOUNCED ? ($validated['bounced_reason'] ?? 'Cheque bounced') : $cheque->bounced_reason,
        ]);

        return back()->with('success', 'Cheque #'.$cheque->cheque_number.' marked as '.ucfirst($newStatus).'.');
    }

    public function destroy(Cheque $cheque): RedirectResponse
    {
        $this->authorize('create', CashAccount::class);

        if ($cheque->status === Cheque::STATUS_CLEARED) {
            return back()->with('error', 'Cleared cheque cannot be deleted.');
        }

        $cheque->delete();

        return back()->with('success', 'Cheque deleted.');
    }
}
