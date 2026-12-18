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

    $allLedgerRows = collect($statement['rows'] ?? []);

    $filterParams = array_filter([
        'book' => $book,
        'from' => $from,
        'to' => $to,
        'type' => $type,
        'search' => $search,
    ], fn ($v) => $v !== null && $v !== '');
@endphp
@extends('layouts.admin')

@section('title', 'Party Ledger — ProWave Technologies')
@section('page_title', 'Accounting')
@section('page_subtitle', 'Party ledger')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting.css') }}?v={{ filemtime(public_path('assets/css/accounting.css')) }}">
@endpush

@section('content')
    <x-admin.page-header title="{{ $party->party_name }}" subtitle="Code: {{ $party->party_code }} | Type: {{ ucfirst($party->party_type) }}">
        <x-slot:actions>
            <a href="{{ route('ledger.statement', array_merge(['party' => $party], array_filter(['book' => $book, 'from' => $from, 'to' => $to, 'search' => $search, 'group_pending' => $groupPending ? '1' : '0']))) }}" class="btn btn-outline">Print A4 statement</a>
            <a href="{{ route('ledger.export', array_merge(['party' => $party], $filterParams)) }}" class="btn btn-outline">Export CSV</a>
            <a href="{{ route('ledger.adjust', $party) }}" class="btn btn-outline">Adjust</a>
            <a href="{{ route('ledger.index') }}" class="btn btn-outline">&larr; All ledgers</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('ledger.partials.flash')

    <section class="ledger-summary" aria-label="Ledger summary">
        <div class="ledger-summary-item"><span>Opening Receivable</span><strong>{{ number_format($summary['opening_receivable'], 2) }}</strong></div>
        <div class="ledger-summary-item"><span>Opening Payable</span><strong>{{ number_format($summary['opening_payable'], 2) }}</strong></div>
        <div class="ledger-summary-item"><span>Total Sales</span><strong>{{ number_format($summary['total_sales'], 2) }}</strong></div>
        <div class="ledger-summary-item"><span>Total Purchases</span><strong>{{ number_format($summary['total_purchases'], 2) }}</strong></div>
        <div class="ledger-summary-item"><span>Payments Received</span><strong>{{ number_format($summary['total_received'], 2) }}</strong></div>
        <div class="ledger-summary-item"><span>Payments Paid</span><strong>{{ number_format($summary['total_paid'], 2) }}</strong></div>
        <div class="ledger-summary-item"><span>Sales Returns</span><strong>{{ number_format($summary['sales_returns_total'] ?? 0, 2) }}</strong></div>
        <div class="ledger-summary-item"><span>Purchase Returns</span><strong>{{ number_format($summary['purchase_returns_total'] ?? 0, 2) }}</strong></div>
        <div class="ledger-summary-item"><span>Returns adjusted to Receivable</span><strong>{{ number_format($summary['sales_returns_adjusted'] ?? 0, 2) }}</strong></div>
        <div class="ledger-summary-item"><span>Returns adjusted to Payable</span><strong>{{ number_format($summary['purchase_returns_adjusted'] ?? 0, 2) }}</strong></div>
        <div class="ledger-summary-item"><span>Current Receivable</span><strong>{{ number_format($summary['current_receivable'], 2) }}</strong></div>
        <div class="ledger-summary-item"><span>Current Payable</span><strong>{{ number_format($summary['current_payable'], 2) }}</strong></div>
        <div class="ledger-summary-item ledger-summary-item--net"><span>Net Balance</span><strong>{{ LedgerService::formatBalance((float) $summary['net_balance']) }}</strong></div>
    </section>

    <section class="card ledger-card" aria-label="Ledger transactions">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Ledger Transactions</h2>
                <p class="card-subtitle">Detailed item-level entries with truck number, weight, rate, and running balance.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('ledger.show', $party) }}" class="ledger-filters" id="ledgerFilters" role="search">
            @if (count($books) > 1)
                <div class="filter-field">
                    <label for="ledgerBook" class="sr-only">Book</label>
                    <select id="ledgerBook" name="book" class="filter-input js-auto-submit">
                        @foreach ($books as $option)
                            <option value="{{ $option }}" @selected($book === $option)>{{ $option === 'all' ? 'All (Combined)' : ucfirst($option) }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="filter-field filter-field--search">
                <label for="ledgerSearch" class="sr-only">Search transactions</label>
                <input type="search" id="ledgerSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Search product, truck no, hawala or invoice" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="ledgerTypeFilter" class="sr-only">Transaction type</label>
                <select id="ledgerTypeFilter" name="type" class="filter-input js-auto-submit">
                    <option value="">All transactions</option>
                    @foreach ($types as $key => $label)
                        <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="ledgerFrom" class="sr-only">From date</label>
                <input type="date" id="ledgerFrom" name="from" class="filter-input" value="{{ $from }}">
            </div>
            <div class="filter-field">
                <label for="ledgerTo" class="sr-only">To date</label>
                <input type="date" id="ledgerTo" name="to" class="filter-input" value="{{ $to }}">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('ledger.show', $party) }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table ledger-table ledger-table--detailed">
                <thead>
                    <tr>
                        <th scope="col">Inv No</th>
                        <th scope="col">Date</th>
                        <th scope="col">Detail</th>
                        <th scope="col">Truck No</th>
                        <th scope="col">Due Date</th>
                        <th scope="col" class="text-right">Weight</th>
                        <th scope="col" class="text-right">Rate</th>
                        <th scope="col" class="text-right">Debit</th>
                        <th scope="col" class="text-right">Credit</th>
                        <th scope="col" class="text-right">Running Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @if ($showOpeningRow)
                        <tr class="ledger-row-opening">
                            <td class="numeric">—</td>
                            <td class="numeric">—</td>
                            <td>
                                <span class="record-name">OPENING BALANCE</span>
                                <span class="record-subtitle">Brought forward balance</span>
                            </td>
                            <td></td>
                            <td></td>
                            <td class="text-right numeric">—</td>
                            <td class="text-right numeric">—</td>
                            <td class="text-right numeric">{{ $openDebit > 0 ? number_format($openDebit, 2) : '—' }}</td>
                            <td class="text-right numeric">{{ $openCredit > 0 ? number_format($openCredit, 2) : '—' }}</td>
                            <td class="text-right numeric {{ $opening < 0 ? 'ledger-negative' : '' }}"><strong>{{ LedgerService::formatBalance($opening) }}</strong></td>
                        </tr>
                    @endif

                    @forelse ($allLedgerRows as $row)
                        @php
                            $invoiceCell = $row['invoice_no'] ?? $row['reference'] ?? '—';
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
                        <tr>
                            <td class="numeric">{{ $invoiceCell }}</td>
                            <td class="numeric">{{ $row['display_date'] ?: $row['date'] }}</td>
                            <td>
                                @if (! empty($row['url']))
                                    <a href="{{ $row['url'] }}" class="record-name ledger-detail-link">{{ $row['detail'] }}</a>
                                @else
                                    <span class="record-name">{{ $row['detail'] }}</span>
                                @endif
                                <span class="record-subtitle">
                                    {{ $row['sub_detail'] ?: $row['description'] }}
                                    &middot; {{ ucfirst($row['book']) }} book
                                </span>
                            </td>
                            <td class="numeric">{{ $truckCell }}</td>
                            <td class="numeric">{{ $dueCell }}</td>
                            <td class="text-right numeric">
                                @if ($weightFormatted !== '')
                                    {{ $weightFormatted }}
                                    @if (! empty($row['unit_name']))
                                        <span class="ledger-unit">{{ $row['unit_name'] }}</span>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td class="text-right numeric">{{ $row['rate'] !== null ? number_format((float) $row['rate'], 2) : '—' }}</td>
                            <td class="text-right numeric">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '—' }}</td>
                            <td class="text-right numeric">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '—' }}</td>
                            <td class="text-right numeric {{ $rowBalance < 0 ? 'ledger-negative' : '' }}"><strong>{{ LedgerService::formatBalance($rowBalance) }}</strong></td>
                        </tr>
                    @empty
                        @if (! $showOpeningRow)
                            <tr><td colspan="10" class="table-empty-cell">No transactions for the selected filters.</td></tr>
                        @endif
                    @endforelse
                </tbody>
                @if ($showOpeningRow || $allLedgerRows->isNotEmpty())
                    <tfoot>
                        <tr>
                            <th colspan="7" class="text-left">Net Balance ({{ $closingLabel }})</th>
                            <th class="text-right numeric">{{ number_format((float) $statement['total_debit'], 2) }}</th>
                            <th class="text-right numeric">{{ number_format((float) $statement['total_credit'], 2) }}</th>
                            <th class="text-right numeric {{ $closing < 0 ? 'ledger-negative' : '' }}">{{ LedgerService::formatBalance($closing) }}</th>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/accounting.js') }}" defer></script>
@endpush
