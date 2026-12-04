@extends('layouts.admin')

@section('title', 'Party Ledger — TradeAxis BMS')
@section('page_title', 'Accounting')
@section('page_subtitle', 'Party ledger')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="{{ $party->party_name }}" subtitle="Code: {{ $party->party_code }} | Type: {{ ucfirst($party->party_type) }}">
        <x-slot:actions>
            <a href="{{ route('ledger.statement', $party, array_filter(['book' => $book, 'from' => $from, 'to' => $to])) }}" class="btn btn-outline">Print A4 statement</a>
            <a href="{{ route('ledger.export', $party, array_filter(['book' => $book, 'from' => $from, 'to' => $to, 'type' => $type, 'search' => $search])) }}" class="btn btn-outline">Export CSV</a>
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
        <div class="ledger-summary-item ledger-summary-item--net"><span>Net Balance</span><strong>{{ number_format($summary['net_balance'], 2) }}</strong></div>
    </section>

    <section class="card ledger-card" aria-label="Ledger transactions">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Ledger Transactions</h2>
                <p class="card-subtitle">Chronological entries with running balance per book.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('ledger.show', $party) }}" class="ledger-filters" id="ledgerFilters" role="search">
            @if (count($books) > 1)
                <div class="filter-field">
                    <label for="ledgerBook" class="sr-only">Book</label>
                    <select id="ledgerBook" name="book" class="filter-input js-auto-submit">
                        <option value="">Both books</option>
                        @foreach ($books as $option)
                            <option value="{{ $option }}" @selected($book === $option)>{{ ucfirst($option) }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="filter-field filter-field--search">
                <label for="ledgerSearch" class="sr-only">Search transactions</label>
                <input type="search" id="ledgerSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Search description or reference" autocomplete="off">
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
            <table class="data-table ledger-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Transaction ID</th>
                        <th scope="col">Description</th>
                        <th scope="col" class="text-right">Debit</th>
                        <th scope="col" class="text-right">Credit</th>
                        <th scope="col" class="text-right">Running Balance</th>
                        <th scope="col">Reference</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="numeric">{{ $row['date'] }}</td>
                            <td><code class="record-code">{{ $row['transaction_id'] }}</code></td>
                            <td>
                                <span class="record-name">{{ $row['description'] }}</span>
                                <span class="record-subtitle">{{ ucfirst($row['book']) }} book</span>
                            </td>
                            <td class="text-right numeric">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '—' }}</td>
                            <td class="text-right numeric">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '—' }}</td>
                            <td class="text-right numeric">{{ number_format($row['running_balance'], 2) }}</td>
                            <td>{{ $row['reference'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="table-empty-cell">No transactions for the selected filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/accounting.js') }}" defer></script>
@endpush
