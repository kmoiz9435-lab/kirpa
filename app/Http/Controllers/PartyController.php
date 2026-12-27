<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePartyRequest;
use App\Http\Requests\UpdatePartyRequest;
use App\Models\LedgerAdjustment;
use App\Models\Party;
use App\Models\Purchase;
use App\Models\Sale;
use App\Services\LedgerService;
use App\Services\PartyLedgerService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PartyController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly PartyLedgerService $ledger,
        private readonly LedgerService $accountingLedger,
    ) {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Party::class);

        $search = trim((string) $request->input('search', ''));
        $type = in_array($request->input('party_type'), [
            Party::TYPE_CUSTOMER, Party::TYPE_SUPPLIER, Party::TYPE_BOTH,
        ], true) ? $request->input('party_type') : null;
        $status = in_array($request->input('status'), [Party::STATUS_ACTIVE, Party::STATUS_INACTIVE], true)
            ? $request->input('status')
            : null;

        $parties = Party::query()
            ->search($search)
            ->ofType($type)
            ->ofStatus($status)
            ->latest()
            ->paginate((int) config('parties.per_page', 15))
            ->withQueryString();

        $balances = [];
        foreach ($parties as $party) {
            $summary = $this->accountingLedger->summary($party);
            $balances[$party->id] = (float) ($summary['net_balance'] ?? 0);
        }

        return view('parties.index', [
            'parties' => $parties,
            'balances' => $balances,
            'search' => $search,
            'partyType' => $type,
            'status' => $status,
            'hasFilters' => $search !== '' || $type !== null || $status !== null,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Party::class);

        return view('parties.create', [
            'party' => new Party([
                'party_type' => Party::TYPE_BOTH,
                'status' => Party::STATUS_ACTIVE,
                'opening_receivable' => 0,
                'opening_payable' => 0,
            ]),
        ]);
    }

    public function store(StorePartyRequest $request): RedirectResponse
    {
        $this->authorize('create', Party::class);

        $validated = $request->validated();

        $party = DB::transaction(function () use ($validated) {
            $validated['party_code'] = Party::generateCode();
            $validated['opening_receivable'] ??= 0;
            $validated['opening_payable'] ??= 0;

            return Party::create($validated);
        });

        return redirect()->route('parties.index')
            ->with('success', 'Party "'.$party->party_name.'" was created with code '.$party->party_code.'.');
    }

    public function show(Party $party): View
    {
        $this->authorize('view', $party);

        $purchases = Purchase::query()
            ->where('party_id', $party->id)
            ->where('status', Purchase::STATUS_CONFIRMED)
            ->latest('purchase_date')
            ->limit(10)
            ->get()
            ->map(fn (Purchase $purchase) => [
                'date' => $purchase->purchase_date,
                'type' => 'Purchase',
                'invoice' => $purchase->invoice_number,
                'url' => route('purchases.show', $purchase),
                'total' => (float) $purchase->grand_total,
                'due' => (float) $purchase->due_amount,
            ]);

        $sales = Sale::query()
            ->where('party_id', $party->id)
            ->where('status', Sale::STATUS_CONFIRMED)
            ->latest('sale_date')
            ->limit(10)
            ->get()
            ->map(fn (Sale $sale) => [
                'date' => $sale->sale_date,
                'type' => 'Sale',
                'invoice' => $sale->invoice_number,
                'url' => route('sales.show', $sale),
                'total' => (float) $sale->grand_total,
                'due' => (float) $sale->due_amount,
            ]);

        $adjustments = LedgerAdjustment::query()
            ->where('party_id', $party->id)
            ->latest('adjustment_date')
            ->limit(10)
            ->get()
            ->map(function (LedgerAdjustment $adjustment) use ($party) {
                $isDebit = ($adjustment->book === 'receivable' && $adjustment->direction === 'increase')
                    || ($adjustment->book === 'payable' && $adjustment->direction === 'decrease');
                $isJournal = str_starts_with((string) $adjustment->reference, 'JRN-');

                return [
                    'date' => $adjustment->adjustment_date,
                    'type' => $isJournal ? 'Journal' : 'Adjustment',
                    'invoice' => $adjustment->reference ?: 'ADJ-'.$adjustment->id,
                    'url' => route('ledger.show', $party),
                    'total' => (float) $adjustment->amount,
                    'debit' => $isDebit ? (float) $adjustment->amount : null,
                    'credit' => ! $isDebit ? (float) $adjustment->amount : null,
                    'due' => null,
                ];
            });

        return view('parties.show', [
            'party' => $party,
            'summary' => $this->accountingLedger->summary($party),
            'transactions' => $purchases->concat($sales)->concat($adjustments)->sortByDesc('date')->take(10)->values(),
        ]);
    }

    public function edit(Party $party): View
    {
        $this->authorize('view', $party);

        return view('parties.edit', ['party' => $party]);
    }

    public function update(UpdatePartyRequest $request, Party $party): RedirectResponse
    {
        $this->authorize('update', $party);

        $validated = $request->validated();

        // The generated code and opening balances are set, never accumulated:
        // editing replaces the stored values instead of adding to them again.
        unset($validated['party_code']);
        $validated['opening_receivable'] ??= 0;
        $validated['opening_payable'] ??= 0;

        DB::transaction(fn () => $party->update($validated));

        return redirect()->route('parties.index')
            ->with('success', 'Party "'.$party->party_name.'" was updated successfully.');
    }

    public function destroy(Party $party): RedirectResponse
    {
        $this->authorize('delete', $party);

        if ($party->hasTransactions()) {
            return redirect()->route('parties.index')->with(
                'error',
                'This party cannot be deleted because transactions are linked to it. Set its status to inactive instead.'
            );
        }

        DB::transaction(fn () => $party->delete());

        return redirect()->route('parties.index')
            ->with('success', 'Party was deleted successfully.');
    }
}
