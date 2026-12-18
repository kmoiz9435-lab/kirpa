@extends('layouts.admin')

@section('title', 'Broker Ledger — ProWave Technologies')
@section('page_title', 'Brokers')
@section('page_subtitle', 'Broker commission ledger')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/brokers.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="{{ $broker->broker_name }}" subtitle="Code: {{ $broker->broker_code }} | Scope: {{ ucfirst($broker->applicable_on) }}">
        <x-slot:actions>
            <a href="{{ route('brokers.payments.create', ['broker_id' => $broker->id]) }}" class="btn btn-primary">Pay Commission</a>
            <a href="{{ route('brokers.ledger.statement', $broker, array_filter(['from' => $from, 'to' => $to])) }}" class="btn btn-outline">Print A4 statement</a>
            <a href="{{ route('brokers.ledger.export', $broker, array_filter(['from' => $from, 'to' => $to, 'type' => $type, 'search' => $search])) }}" class="btn btn-outline">Export CSV</a>
            <a href="{{ route('brokers.ledger.adjust', $broker) }}" class="btn btn-outline">Adjust</a>
            <a href="{{ route('brokers.show', $broker) }}" class="btn btn-outline">&larr; Profile</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('brokers.partials.flash')

    <section class="broker-ledger-summary" aria-label="Broker ledger summary">
        <div class="broker-ledger-item"><span>Opening Payable</span><strong>{{ number_format($summary['opening_payable'], 2) }}</strong></div>
        <div class="broker-ledger-item"><span>Total Commission Earned</span><strong>{{ number_format($summary['total_commission'], 2) }}</strong></div>
        <div class="broker-ledger-item"><span>Total Paid</span><strong>{{ number_format($summary['total_paid'], 2) }}</strong></div>
        <div class="broker-ledger-item broker-ledger-item--payable"><span>Current Payable</span><strong>{{ number_format($summary['current_payable'], 2) }}</strong></div>
    </section>

    <section class="card party-card" aria-label="Broker ledger transactions">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Ledger Transactions</h2>
                <p class="card-subtitle">Chronological commission &amp; payout history with running payable balance.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('brokers.ledger.show', $broker) }}" class="party-filters js-filter-form" role="search">
            <div class="filter-field filter-field--search">
                <label for="ledgerSearch" class="sr-only">Search transactions</label>
                <input type="search" id="ledgerSearch" name="search" class="filter-input"
                       value="{{ $search }}" placeholder="Search description or reference" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="ledgerType" class="sr-only">Transaction type</label>
                <select id="ledgerType" name="type" class="filter-input js-auto-submit">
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
                    <a href="{{ route('brokers.ledger.show', $broker) }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table party-table broker-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Ref</th>
                        <th scope="col">Description</th>
                        <th scope="col" class="text-right">Debit (Paid)</th>
                        <th scope="col" class="text-right">Credit (Earned)</th>
                        <th scope="col" class="text-right">Running Payable</th>
                        <th scope="col">Reference</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="numeric">{{ $row['date'] }}</td>
                            <td><code class="record-code">{{ $row['transaction_id'] }}</code></td>
                            <td>{{ $row['description'] }}</td>
                            <td class="text-right numeric">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '—' }}</td>
                            <td class="text-right numeric">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '—' }}</td>
                            <td class="text-right numeric"><strong>{{ number_format($row['running_balance'], 2) }}</strong></td>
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
    <script src="{{ asset('assets/js/brokers.js') }}" defer></script>
@endpush
