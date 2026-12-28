<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreJournalEntryRequest;
use App\Models\CashAccount;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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

        $partyRows = Party::query()->orderBy('party_name')->limit(10)->get()
            ->map(fn (Party $party) => [
                'party' => $party,
                'summary' => $this->ledger->summary($party),
            ]);

        return view('accounting.dashboard', [
            'totals' => $this->ledger->totals(),
            'journalTotals' => $this->journals->totals(),
            'parties' => $partyRows,
        ]);
    }

    public function trialBalance(Request $request): View
    {
        $this->authorize('manageJournal', Party::class);

        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');

        $trial = $this->journals->trialBalance($from, $to);

        return view('accounting.trial-balance', [
            'trial' => $trial,
            'ledgerTotals' => $this->ledger->totals(),
            'from' => $from,
            'to' => $to,
            'hasFilters' => (bool) ($from || $to),
        ]);
    }

    public function chartIndex(): View
    {
        $this->authorize('manageJournal', Party::class);

        $systemCodes = ['1000', '1100', '1200', '1300', '1310', '1400', '2000', '2100', '3000', '3100', '3200', '4000', '4100', '4200', '5000'];

        $accounts = ChartOfAccount::query()
            ->whereNotIn('code', $systemCodes)
            ->orderBy('code')
            ->get()
            ->map(fn (ChartOfAccount $account) => [
                'account' => $account,
                'balance' => $this->journals->accountBalance($account->id),
            ]);

        $numericCodes = ChartOfAccount::query()->pluck('code')
            ->filter(fn ($c) => ctype_digit((string) $c))
            ->map(fn ($c) => (int) $c);
        $suggestedCode = (string) ($numericCodes->isNotEmpty() ? ((int) floor($numericCodes->max() / 10) * 10 + 10) : 1110);
        while (ChartOfAccount::query()->where('code', $suggestedCode)->exists()) {
            $suggestedCode = (string) ((int) $suggestedCode + 10);
        }

        return view('accounting.chart', [
            'accounts' => $accounts,
            'suggestedCode' => $suggestedCode,
        ]);
    }

    public function storeChartAccount(Request $request): RedirectResponse
    {
        $this->authorize('manageJournal', Party::class);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:chart_of_accounts,code'],
            'name' => ['required', 'string', 'max:120'],
            'account_category' => ['required', Rule::in(['bank', 'cash', 'asset', 'liability', 'equity', 'income', 'expense'])],
            'opening_balance' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'account_number' => ['nullable', 'string', 'max:80'],
        ]);

        $category = (string) $validated['account_category'];
        $accountType = in_array($category, ['bank', 'cash'], true) ? 'asset' : $category;
        $openingBalance = round((float) ($validated['opening_balance'] ?? 0), 2);
        $name = trim((string) $validated['name']);
        $code = trim((string) $validated['code']);

        DB::transaction(function () use ($code, $name, $category, $accountType, $openingBalance, $validated, $request) {
            $account = ChartOfAccount::create([
                'code' => $code,
                'name' => $name,
                'account_type' => $accountType,
                'status' => 'active',
            ]);

            if (in_array($category, ['bank', 'cash'], true)) {
                $existingCash = CashAccount::query()
                    ->whereRaw('LOWER(account_name) = ?', [mb_strtolower($name)])
                    ->exists();
                if (! $existingCash) {
                    CashAccount::create([
                        'account_name' => $name,
                        'account_type' => $category === 'bank' ? CashAccount::TYPE_BANK : CashAccount::TYPE_CASH,
                        'opening_balance' => $openingBalance,
                        'bank_name' => trim((string) ($validated['bank_name'] ?? '')) ?: ($category === 'bank' ? $name : null),
                        'account_number' => trim((string) ($validated['account_number'] ?? '')) ?: null,
                        'status' => CashAccount::STATUS_ACTIVE,
                    ]);
                }
            }

            if ($openingBalance > 0) {
                $offset = ChartOfAccount::query()
                    ->where('id', '!=', $account->id)
                    ->where('code', '5000')
                    ->first()
                    ?? ChartOfAccount::query()
                        ->where('id', '!=', $account->id)
                        ->where('account_type', 'equity')
                        ->first()
                    ?? ChartOfAccount::create([
                        'code' => '5000',
                        'name' => 'Capital',
                        'account_type' => 'equity',
                        'status' => 'active',
                    ]);

                $isDebitNormal = in_array($accountType, ['asset', 'expense'], true);

                $this->journals->create([
                    'entry_date' => now()->toDateString(),
                    'description' => 'Opening balance for '.$code.' '.$name,
                    'reference' => 'opening_account:'.$account->id,
                    'lines' => [
                        [
                            'chart_account_id' => $account->id,
                            'debit' => $isDebitNormal ? $openingBalance : 0,
                            'credit' => $isDebitNormal ? 0 : $openingBalance,
                            'description' => 'Opening balance',
                        ],
                        [
                            'chart_account_id' => $offset->id,
                            'debit' => $isDebitNormal ? 0 : $openingBalance,
                            'credit' => $isDebitNormal ? $openingBalance : 0,
                            'description' => 'Opening balance offset',
                        ],
                    ],
                ], $request->user()?->id);
            }
        });

        return redirect()->route('accounting.chart.index')
            ->with('success', 'Account "'.$name.'" was created'.($openingBalance > 0 ? ' with opening balance '.number_format($openingBalance, 2).'.' : '.'));
    }

    public function updateChartAccount(Request $request, ChartOfAccount $account): RedirectResponse
    {
        $this->authorize('manageJournal', Party::class);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:chart_of_accounts,code,'.$account->id],
            'name' => ['required', 'string', 'max:120'],
            'account_type' => ['required', 'in:asset,liability,equity,income,expense'],
            'status' => ['required', 'in:active,inactive'],
        ]);

        $oldName = $account->name;
        $newName = trim($validated['name']);

        DB::transaction(function () use ($account, $validated, $oldName, $newName): void {
            $account->update([
                'code' => trim($validated['code']),
                'name' => $newName,
                'account_type' => $validated['account_type'],
                'status' => $validated['status'],
            ]);

            if ($oldName !== $newName) {
                CashAccount::whereRaw('LOWER(account_name) = ?', [strtolower($oldName)])
                    ->update(['account_name' => $newName]);
            }
        });

        return redirect()->route('accounting.chart.index')
            ->with('success', 'Account "'.$newName.'" was updated.');
    }

    public function toggleChartAccount(ChartOfAccount $account): RedirectResponse
    {
        $this->authorize('manageJournal', Party::class);

        $account->update([
            'status' => $account->status === 'active' ? 'inactive' : 'active',
        ]);

        return redirect()->route('accounting.chart.index')
            ->with('success', 'Account '.$account->code.' status updated.');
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
            'accounts' => ChartOfAccount::query()
                ->where('status', 'active')
                ->whereNotIn('code', ['1200', '1300'])
                ->where(function ($q) {
                    $q->where('name', 'not like', '%Inventory%')
                      ->where('name', 'not like', '%Stock%')
                      ->where('name', 'not like', '%Sales%')
                      ->where('name', 'not like', '%Purchase%')
                      ->where('name', 'not like', '%Cost of Goods%')
                      ->where('name', 'not like', '%COGS%');
                })
                ->orderBy('code')
                ->get(),
            'parties' => Party::query()->where('status', Party::STATUS_ACTIVE)->orderBy('party_name')->get(['id', 'party_name', 'party_code', 'party_type']),
            'suggestedNumber' => 'JRN-'.str_pad((string) (JournalEntry::query()->max('id') + 1), 5, '0', STR_PAD_LEFT),
        ]);
    }

    public function searchJournalTargets(Request $request)
    {
        $this->authorize('manageJournal', Party::class);

        $term = trim((string) $request->query('q', ''));

        $accounts = ChartOfAccount::query()
            ->where('status', 'active')
            ->whereNotIn('code', ['1200', '1300'])
            ->where(function ($q) {
                $q->where('name', 'not like', '%Inventory%')
                  ->where('name', 'not like', '%Stock%')
                  ->where('name', 'not like', '%Sales%')
                  ->where('name', 'not like', '%Purchase%')
                  ->where('name', 'not like', '%Cost of Goods%')
                  ->where('name', 'not like', '%COGS%');
            })
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($sub) use ($term) {
                    $sub->where('code', 'like', '%'.$term.'%')
                        ->orWhere('name', 'like', '%'.$term.'%');
                });
            })
            ->orderBy('code')
            ->limit(20)
            ->get()
            ->map(fn (ChartOfAccount $a) => [
                'value' => 'account:'.$a->id,
                'label' => $a->code.' — '.$a->name,
                'group' => 'Chart of Accounts',
            ]);

        $parties = Party::query()
            ->where('status', Party::STATUS_ACTIVE)
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($sub) use ($term) {
                    $sub->where('party_name', 'like', '%'.$term.'%')
                        ->orWhere('party_code', 'like', '%'.$term.'%')
                        ->orWhere('mobile', 'like', '%'.$term.'%');
                });
            })
            ->orderBy('party_name')
            ->limit(20)
            ->get(['id', 'party_name', 'party_code', 'party_type'])
            ->map(fn (Party $p) => [
                'value' => 'party:'.$p->id,
                'label' => $p->party_name.' ('.$p->party_code.') — '.ucfirst($p->party_type),
                'group' => 'Parties',
            ]);

        $brokers = \App\Models\Broker::query()
            ->where('status', \App\Models\Broker::STATUS_ACTIVE)
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($sub) use ($term) {
                    $sub->where('broker_name', 'like', '%'.$term.'%')
                        ->orWhere('broker_code', 'like', '%'.$term.'%')
                        ->orWhere('mobile', 'like', '%'.$term.'%');
                });
            })
            ->orderBy('broker_name')
            ->limit(20)
            ->get(['id', 'broker_name', 'broker_code'])
            ->map(fn ($b) => [
                'value' => 'broker:'.$b->id,
                'label' => $b->broker_name.($b->broker_code ? ' ('.$b->broker_code.')' : '').' — Broker',
                'group' => 'Brokers',
            ]);

        return response()->json([
            'results' => $accounts->concat($parties)->concat($brokers)->values(),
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
            'entry' => $journal->load(['lines.account', 'lines.party', 'user']),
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
