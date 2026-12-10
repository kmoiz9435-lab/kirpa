@php
    use App\Services\LedgerService;

    $isPayableBook = $book === LedgerService::BOOK_PAYABLE;
    $opening = (float) $statement['opening'];
    $showOpeningRow = ! ($statement['has_sub_filter'] ?? false);
    $openDebit = $isPayableBook ? ($opening < 0 ? abs($opening) : 0.0) : ($opening > 0 ? $opening : 0.0);
    $openCredit = $isPayableBook ? ($opening > 0 ? $opening : 0.0) : ($opening < 0 ? abs($opening) : 0.0);

    $closing = (float) $statement['closing'];
    $closingLabel = $isPayableBook
        ? ($closing > 0 ? 'Payable' : ($closing < 0 ? 'Receivable' : 'Settled'))
        : ($closing > 0 ? 'Receivable' : ($closing < 0 ? 'Payable' : 'Settled'));

    $allRows = collect($statement['rows'] ?? []);
    $hasAnyRows = $showOpeningRow || $allRows->isNotEmpty();

    $companyName = isset($company) ? $company->name() : app(\App\Services\CompanyService::class)->name();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $party->party_name }} — Party Statement — {{ $companyName }}</title>
    <link rel="stylesheet" href="{{ asset('assets/css/ledger-statement.css') }}?v={{ filemtime(public_path('assets/css/ledger-statement.css')) }}">
</head>
<body>
    <div class="statement-controls no-print">
        <form method="GET" action="{{ route('ledger.statement', $party) }}" class="statement-form">
            <select name="party_id" class="statement-input" aria-label="Select party" onchange="this.form.submit()">
                @foreach ($allParties ?? [] as $optionParty)
                    <option value="{{ $optionParty->id }}" @selected($optionParty->id === $party->id)>
                        {{ $optionParty->party_name }} ({{ $optionParty->party_code }})
                    </option>
                @endforeach
            </select>
            @if (count($books) > 1)
                <select name="book" class="statement-input" aria-label="Select book" onchange="this.form.submit()">
                    @foreach ($books as $option)
                        <option value="{{ $option }}" @selected($book === $option)>{{ $option === 'all' ? 'All (Combined)' : ucfirst($option) }}</option>
                    @endforeach
                </select>
            @endif
            <input type="search" name="search" class="statement-input" value="{{ $search ?? '' }}" placeholder="Search detail / truck no" aria-label="Search">
            <input type="date" name="from" class="statement-input" value="{{ $from }}" aria-label="From date">
            <input type="date" name="to" class="statement-input" value="{{ $to }}" aria-label="To date">
            <button type="submit" class="statement-button">Apply</button>
            <button type="button" class="statement-button" onclick="window.print()">Print / Save as PDF</button>
            <a class="statement-button statement-button--link" href="{{ route('ledger.export', array_merge(['party' => $party], array_filter(['book' => $book, 'from' => $from, 'to' => $to, 'search' => $search ?? null]))) }}">Export CSV</a>
            <a class="statement-button statement-button--link" href="{{ route('ledger.show', array_merge(['party' => $party], array_filter(['book' => $book, 'from' => $from, 'to' => $to, 'search' => $search ?? null]))) }}">Back to ledger</a>
        </form>
    </div>

    <div class="statement-sheet">
        <div class="khata-meta-bar">
            <div class="khata-meta-left">
                <strong>{{ $companyName }}</strong>
                <span>&middot; Party Statement</span>
                <span>&middot; {{ $statement['book'] === 'all' ? 'Combined (Sale & Purchase) Ledger' : ucfirst($statement['book']).' Ledger' }}</span>
            </div>
            <div class="khata-meta-right">
                <span>{{ $party->party_code }}</span>
                @if ($party->mobile)
                    <span>&middot; {{ $party->mobile }}</span>
                @endif
                @if ($party->city)
                    <span>&middot; {{ $party->city }}</span>
                @endif
                <span>&middot; {{ $from ?: 'Beginning' }} to {{ $to ?: 'Latest' }}</span>
            </div>
        </div>

        <header class="khata-party-banner">
            <h1>{{ strtoupper($party->party_name) }}</h1>
        </header>

        <table class="khata-table">
            <thead>
                <tr>
                    <th class="col-inv">INV NO</th>
                    <th class="col-date">DATE</th>
                    <th class="col-detail">DETAIL</th>
                    <th class="col-truck">TRUCK NO</th>
                    <th class="col-due">DUE DATE</th>
                    <th class="num col-weight">WEIGHT</th>
                    <th class="num col-rate">RATE</th>
                    <th class="num col-debit">DEBIT</th>
                    <th class="num col-credit">CREDIT</th>
                    <th class="num col-balance">BALANCE</th>
                </tr>
            </thead>
            <tbody>
                @if ($showOpeningRow)
                    <tr class="khata-row khata-row--opening">
                        <td class="col-inv"></td>
                        <td class="col-date"></td>
                        <td class="col-detail">OPENING BALANCE</td>
                        <td class="col-truck"></td>
                        <td class="col-due"></td>
                        <td class="num col-weight"></td>
                        <td class="num col-rate"></td>
                        <td class="num col-debit">{{ $openDebit > 0 ? number_format($openDebit, 2) : '' }}</td>
                        <td class="num col-credit">{{ $openCredit > 0 ? number_format($openCredit, 2) : '' }}</td>
                        <td class="num col-balance {{ $opening < 0 ? 'is-negative' : '' }}">{{ LedgerService::formatBalance($opening) }}</td>
                    </tr>
                @endif

                @foreach ($allRows as $row)
                    @php
                        $invoiceCell = $row['invoice_no'] ?? $row['reference'] ?? '';
                        $truckCell = $row['truck_no'] ?? '';
                        $dueParts = [];
                        if (! empty($row['due_date_short'])) {
                            $dueParts[] = $row['due_date_short'];
                        }
                        if (isset($row['credit_days']) && $row['credit_days'] !== null) {
                            $dueParts[] = $row['credit_days'].'d';
                        }
                        $dueCell = implode(' · ', $dueParts);
                        $weightFormatted = LedgerService::formatWeight($row['weight']);
                        $rowBalance = (float) $row['running_balance'];
                    @endphp
                    <tr class="khata-row">
                        <td class="col-inv">{{ $invoiceCell }}</td>
                        <td class="col-date">{{ $row['display_date'] ?: $row['date'] }}</td>
                        <td class="col-detail">
                            <span>{{ strtoupper($row['detail']) }}</span>
                            @if (! empty($row['unit_name']) && $weightFormatted !== '')
                                <span class="khata-unit-tag">{{ strtoupper($row['unit_name']) }}</span>
                            @endif
                        </td>
                        <td class="col-truck">{{ $truckCell }}</td>
                        <td class="col-due">{{ $dueCell }}</td>
                        <td class="num col-weight">{{ $weightFormatted }}</td>
                        <td class="num col-rate">{{ $row['rate'] !== null ? number_format((float) $row['rate'], 2) : '' }}</td>
                        <td class="num col-debit">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '' }}</td>
                        <td class="num col-credit">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '' }}</td>
                        <td class="num col-balance {{ $rowBalance < 0 ? 'is-negative' : '' }}">{{ LedgerService::formatBalance($rowBalance) }}</td>
                    </tr>
                @endforeach

                @if (! $hasAnyRows)
                    <tr><td colspan="10" class="statement-empty">No transactions in this period.</td></tr>
                @endif
            </tbody>
            <tfoot>
                <tr class="khata-total-row">
                    <td colspan="7">NET CLOSING BALANCE ({{ strtoupper($closingLabel) }})</td>
                    <td class="num col-debit">{{ number_format((float) $statement['total_debit'], 2) }}</td>
                    <td class="num col-credit">{{ number_format((float) $statement['total_credit'], 2) }}</td>
                    <td class="num col-balance {{ $closing < 0 ? 'is-negative' : '' }}">{{ LedgerService::formatBalance($closing) }}</td>
                </tr>
            </tfoot>
        </table>

        <section class="khata-summary-strip">
            <div><span>Opening</span><strong>{{ LedgerService::formatBalance($opening) }}</strong></div>
            <div><span>Total Debit</span><strong>{{ number_format((float) $statement['total_debit'], 2) }}</strong></div>
            <div><span>Total Credit</span><strong>{{ number_format((float) $statement['total_credit'], 2) }}</strong></div>
            <div class="is-closing"><span>Closing ({{ $closingLabel }})</span><strong>{{ LedgerService::formatBalance($closing) }}</strong></div>
        </section>

        <footer class="statement-footer">
            <p>Powered by ProWave Technologies &middot; +923259385085 &middot; {{ now()->format('d M Y H:i') }}</p>
        </footer>
    </div>
</body>
</html>
