<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreJournalEntryRequest;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Party;
use App\Services\JournalService;
use App\Services\LedgerService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AccountingController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly LedgerService $ledger,
        private readonly JournalService $journals,
    ) {
    }

    public function dashboard(): View
    {
        $this->authorize('manageJournal', Party::class);

        return view('accounting.dashboard', [
            'totals' => $this->ledger->totals(),
            'journalTotals' => $this->journals->totals(),
            'parties' => Party::query()->orderBy('party_name')->limit(10)->get(),
        ]);
    }

    public function chartIndex(): View
    {
        $this->authorize('manageJournal', Party::class);

        $accounts = ChartOfAccount::query()->orderBy('code')->get()
            ->map(fn (ChartOfAccount $account) => [
                'account' => $account,
                'balance' => $this->journals->accountBalance($account->id),
            ]);

        return view('accounting.chart', ['accounts' => $accounts]);
    }

    public function journalsIndex(): View
    {
        $this->authorize('manageJournal', Party::class);

        $entries = JournalEntry::query()->with('user')
            ->latest('entry_date')->latest('id')
            ->paginate((int) config('accounting.per_page', 15));

        return view('accounting.journals.index', [
            'entries' => $entries,
            'totals' => $this->journals->totals(),
        ]);
    }

    public function journalForm(): View
    {
        $this->authorize('manageJournal', Party::class);

        return view('accounting.journals.create', [
            'accounts' => ChartOfAccount::query()->where('status', 'active')->orderBy('code')->get(),
            'suggestedNumber' => 'JRN-'.str_pad((string) (JournalEntry::query()->max('id') + 1), 5, '0', STR_PAD_LEFT),
        ]);
    }

    public function storeJournal(StoreJournalEntryRequest $request): RedirectResponse
    {
        $this->authorize('manageJournal', Party::class);

        $entry = $this->journals->create($request->validated(), $request->user()?->id);

        return redirect()->route('accounting.journals.show', $entry)
            ->with('success', 'Balanced journal '.$entry->entry_number.' was posted.');
    }

    public function journalShow(JournalEntry $journal): View
    {
        $this->authorize('manageJournal', Party::class);

        return view('accounting.journals.show', [
            'entry' => $journal->load(['lines.account', 'user']),
        ]);
    }

    public function generalLedger(Request $request): View
    {
        $this->authorize('manageJournal', Party::class);

        $accountId = $request->integer('chart_account_id') ?: null;
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');

        $lines = JournalLine::query()
            ->with(['entry', 'account'])
            ->when($accountId, fn ($query) => $query->where('chart_account_id', $accountId))
            ->when($from, fn ($query) => $query->whereHas('entry', fn ($q) => $q->whereDate('entry_date', '>=', $from)))
            ->when($to, fn ($query) => $query->whereHas('entry', fn ($q) => $q->whereDate('entry_date', '<=', $to)))
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->orderBy('journal_entries.entry_date')
            ->orderBy('journal_lines.id')
            ->select('journal_lines.*')
            ->paginate((int) config('accounting.per_page', 15))
            ->withQueryString();

        return view('accounting.general-ledger', [
            'lines' => $lines,
            'accounts' => ChartOfAccount::query()->orderBy('code')->get(['id', 'code', 'name']),
            'accountId' => $accountId,
            'from' => $from,
            'to' => $to,
            'totals' => $this->journals->totals(),
            'hasFilters' => $accountId || $from || $to,
        ]);
    }
}
