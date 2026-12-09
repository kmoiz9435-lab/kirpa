<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLedgerAdjustmentRequest;
use App\Models\LedgerAdjustment;
use App\Models\Party;
use App\Services\LedgerService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class PartyLedgerController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly LedgerService $ledger)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('ledgerViewAny', Party::class);

        $search = trim((string) $request->input('search', ''));
        $type = in_array($request->input('party_type'), ['customer', 'supplier', 'both'], true)
            ? $request->input('party_type') : null;

        $parties = Party::query()
            ->search($search)
            ->ofType($type)
            ->orderBy('party_name')
            ->paginate((int) config('accounting.per_page', 15))
            ->withQueryString()
            ->through(fn (Party $party) => ['party' => $party, 'summary' => $this->ledger->summary($party)]);

        return view('ledger.index', [
            'parties' => $parties,
            'search' => $search,
            'type' => $type,
            'hasFilters' => $search !== '' || $type !== null,
        ]);
    }

    public function show(Party $party, Request $request): View
    {
        $this->authorize('ledgerView', $party);

        $book = in_array($request->input('book'), ['receivable', 'payable'], true) ? $request->input('book') : null;
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');
        $type = trim((string) $request->input('type', ''));
        $search = trim((string) $request->input('search', ''));

        $transactions = $this->ledger->transactions($party, $book, $from, $to, $type !== '' ? $type : null, $search !== '' ? $search : null);

        return view('ledger.show', [
            'party' => $party,
            'summary' => $this->ledger->summary($party),
            'rows' => $transactions,
            'books' => $this->books($party),
            'book' => $book,
            'types' => $this->ledger->labels(),
            'from' => $from,
            'to' => $to,
            'type' => $type,
            'search' => $search,
            'hasFilters' => $book || $from || $to || $type !== '' || $search !== '',
        ]);
    }

    public function statement(Party $party, Request $request): View|RedirectResponse
    {
        $this->authorize('ledgerView', $party);

        $requestedPartyId = $request->integer('party_id');
        if ($requestedPartyId > 0 && $requestedPartyId !== $party->id) {
            $targetParty = Party::query()->find($requestedPartyId);
            if ($targetParty) {
                return redirect()->route('ledger.statement', array_filter([
                    'party' => $targetParty,
                    'book' => $request->input('book'),
                    'from' => $request->input('from'),
                    'to' => $request->input('to'),
                ]));
            }
        }

        $books = $party->party_type === Party::TYPE_BOTH
            ? ['all', 'receivable', 'payable']
            : $this->books($party);
        $book = in_array($request->input('book'), $books, true) ? $request->input('book') : ($books[0] ?? 'receivable');
        $from = $request->date('from')?->format('Y-m-d') ?? now()->startOfMonth()->toDateString();
        $to = $request->date('to')?->format('Y-m-d') ?? now()->toDateString();

        return view('ledger.statement', [
            'party' => $party,
            'allParties' => Party::query()->orderBy('party_name')->get(['id', 'party_name', 'party_code', 'party_type']),
            'summary' => $this->ledger->summary($party),
            'books' => $books,
            'statement' => $this->ledger->statement($party, $book, $from, $to),
            'book' => $book,
            'from' => $from,
            'to' => $to,
            'labels' => $this->ledger->labels(),
        ]);
    }

    /** CSV (Excel-compatible) export of the filtered party ledger. */
    public function export(Party $party, Request $request): Response
    {
        $this->authorize('ledgerView', $party);

        $book = in_array($request->input('book'), ['receivable', 'payable'], true) ? $request->input('book') : null;
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');
        $type = trim((string) $request->input('type', ''));
        $search = trim((string) $request->input('search', ''));

        $rows = $this->ledger->transactions(
            $party, $book, $from, $to,
            $type !== '' ? $type : null,
            $search !== '' ? $search : null
        );

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['Date', 'Transaction ID', 'Book', 'Type', 'Description', 'Debit', 'Credit', 'Running Balance', 'Reference']);

        foreach ($rows as $row) {
            fputcsv($stream, [
                $row['date'], $row['transaction_id'], ucfirst($row['book']),
                $this->ledger->labels()[$row['type']] ?? ucfirst($row['type']),
                $row['description'], $row['debit'], $row['credit'], $row['running_balance'], $row['reference'],
            ]);
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="ledger-'.Str::slug($party->party_name).'-'.now()->format('Ymd-His').'.csv"',
        ]);
    }

    public function adjustmentForm(Party $party): View
    {
        $this->authorize('adjustLedger', $party);

        return view('ledger.adjustment', [
            'party' => $party,
            'books' => $this->books($party),
            'summary' => $this->ledger->summary($party),
        ]);
    }

    public function storeAdjustment(StoreLedgerAdjustmentRequest $request, Party $party): RedirectResponse
    {
        $this->authorize('adjustLedger', $party);

        LedgerAdjustment::create(array_merge($request->validated(), [
            'user_id' => $request->user()?->id,
        ]));

        return redirect()->route('ledger.show', $party)
            ->with('success', 'Manual ledger adjustment was recorded.');
    }

    private function books(Party $party): array
    {
        if ($party->party_type === Party::TYPE_CUSTOMER) return ['receivable'];
        if ($party->party_type === Party::TYPE_SUPPLIER) return ['payable'];

        return ['receivable', 'payable'];
    }
}
