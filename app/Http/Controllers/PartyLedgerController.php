<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLedgerAdjustmentRequest;
use App\Models\LedgerAdjustment;
use App\Models\Party;
use App\Services\CompanyService;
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

    public function __construct(
        private readonly LedgerService $ledger,
        private readonly CompanyService $company,
    ) {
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

        $books = $this->booksWithCombined($party);
        $book = in_array($request->input('book'), $books, true) ? $request->input('book') : ($books[0] ?? 'receivable');
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');
        $type = trim((string) $request->input('type', ''));
        $search = trim((string) $request->input('search', ''));
        $groupPending = $request->boolean('group_pending', false);

        $statement = $this->ledger->statement(
            $party,
            $book,
            $from,
            $to,
            $groupPending,
            $type !== '' ? $type : null,
            $search !== '' ? $search : null
        );

        return view('ledger.show', [
            'party' => $party,
            'summary' => $this->ledger->summary($party),
            'statement' => $statement,
            'rows' => $statement['rows'],
            'regularRows' => $statement['regular_rows'],
            'pendingRows' => $statement['pending_rows'],
            'books' => $books,
            'book' => $book,
            'types' => $this->ledger->labels(),
            'from' => $from,
            'to' => $to,
            'type' => $type,
            'search' => $search,
            'groupPending' => $groupPending,
            'hasFilters' => ($request->filled('book') && $book !== ($books[0] ?? 'receivable'))
                || $from || $to || $type !== '' || $search !== '' || ! $groupPending,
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
                    'search' => $request->input('search'),
                    'group_pending' => $request->has('group_pending') ? $request->input('group_pending') : null,
                ], fn ($v) => $v !== null && $v !== ''));
            }
        }

        $books = $this->booksWithCombined($party);
        $book = in_array($request->input('book'), $books, true) ? $request->input('book') : ($books[0] ?? 'receivable');
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');
        $search = trim((string) $request->input('search', ''));
        $groupPending = $request->boolean('group_pending', false);

        return view('ledger.statement', [
            'party' => $party,
            'company' => $this->company,
            'allParties' => Party::query()->orderBy('party_name')->get(['id', 'party_name', 'party_code', 'party_type']),
            'summary' => $this->ledger->summary($party),
            'books' => $books,
            'statement' => $this->ledger->statement(
                $party,
                $book,
                $from,
                $to,
                $groupPending,
                null,
                $search !== '' ? $search : null
            ),
            'book' => $book,
            'from' => $from,
            'to' => $to,
            'search' => $search,
            'groupPending' => $groupPending,
            'labels' => $this->ledger->labels(),
        ]);
    }

    /** CSV (Excel-compatible) export of the detailed party ledger. */
    public function export(Party $party, Request $request): Response
    {
        $this->authorize('ledgerView', $party);

        $books = $this->booksWithCombined($party);
        $book = in_array($request->input('book'), $books, true) ? $request->input('book') : ($books[0] ?? 'receivable');
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');
        $type = trim((string) $request->input('type', ''));
        $search = trim((string) $request->input('search', ''));
        $groupPending = $request->boolean('group_pending', false);

        $statement = $this->ledger->statement(
            $party,
            $book,
            $from,
            $to,
            $groupPending,
            $type !== '' ? $type : null,
            $search !== '' ? $search : null
        );

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, [
            'Date',
            'Detail',
            'Truck No',
            'Weight',
            'Unit',
            'Rate',
            'Debit',
            'Credit',
            'Balance',
            'Status',
            'Description',
            'Reference',
            'Transaction ID',
        ]);

        if (! $statement['has_sub_filter'] && (abs((float) $statement['opening']) >= 0.005 || $from !== null)) {
            $open = (float) $statement['opening'];
            $isPayableBook = $book === LedgerService::BOOK_PAYABLE;
            $openDebit = $isPayableBook ? ($open < 0 ? abs($open) : 0.0) : ($open > 0 ? $open : 0.0);
            $openCredit = $isPayableBook ? ($open > 0 ? $open : 0.0) : ($open < 0 ? abs($open) : 0.0);

            fputcsv($stream, [
                '',
                'OPENING BALANCE',
                '',
                '',
                '',
                '',
                $openDebit > 0 ? $openDebit : '',
                $openCredit > 0 ? $openCredit : '',
                LedgerService::formatBalance($open),
                'Opening',
                'Opening balance',
                'Opening balance',
                'OPEN',
            ]);
        }

        $writeRow = function (array $row, string $statusLabel) use ($stream): void {
            $truckOrDue = $row['truck_no'] ?: ($row['is_pending_soda'] && $row['due_date_short'] ? $row['due_date_short'] : '');
            fputcsv($stream, [
                $row['display_date'] ?: $row['date'],
                $row['detail'],
                $truckOrDue,
                $row['weight'] !== null ? $row['weight'] : '',
                $row['unit_name'] ?? '',
                $row['rate'] !== null ? $row['rate'] : '',
                $row['debit'] > 0 ? $row['debit'] : '',
                $row['credit'] > 0 ? $row['credit'] : '',
                LedgerService::formatBalance((float) $row['running_balance']),
                $statusLabel,
                $row['description'],
                $row['reference'],
                $row['transaction_id'],
            ]);
        };

        foreach ($statement['regular_rows'] as $row) {
            $writeRow($row, ! empty($row['is_pending_soda']) ? 'Pending Soda' : ucfirst((string) $row['book']));
        }

        if ($statement['pending_rows']->isNotEmpty()) {
            fputcsv($stream, ['', 'PENDING SODA', '', '', '', '', '', '', '', '', '', '', '']);
            foreach ($statement['pending_rows'] as $row) {
                $writeRow($row, 'Pending Soda');
            }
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
        if ($party->party_type === Party::TYPE_CUSTOMER) {
            return ['receivable'];
        }
        if ($party->party_type === Party::TYPE_SUPPLIER) {
            return ['payable'];
        }

        return ['receivable', 'payable'];
    }

    private function booksWithCombined(Party $party): array
    {
        if ($party->party_type === Party::TYPE_BOTH) {
            return [LedgerService::BOOK_ALL, LedgerService::BOOK_RECEIVABLE, LedgerService::BOOK_PAYABLE];
        }

        return $this->books($party);
    }
}
