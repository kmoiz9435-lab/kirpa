@extends('layouts.admin')

@section('title', 'Party Ledger — ProWave Technologies')
@section('page_title', 'Accounting')
@section('page_subtitle', 'Party ledgers')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Party Ledgers" subtitle="Customers and suppliers with live balances from real transactions.">
        <x-slot:actions>
            <a href="{{ route('accounting.dashboard') }}" class="btn btn-outline">Accounting overview</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('ledger.partials.flash')

    <section class="card ledger-card" aria-label="Party ledger list">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Parties</h2>
                <p class="card-subtitle">{{ $parties->total() }} ledger account(s)</p>
            </div>
        </div>

        <form method="GET" action="{{ route('ledger.index') }}" class="ledger-filters" id="ledgerFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="ledgerSearch" class="sr-only">Search parties</label>
                <input type="search" id="ledgerSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Search party name or code" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="ledgerType" class="sr-only">Party type</label>
                <select id="ledgerType" name="party_type" class="filter-input js-auto-submit">
                    <option value="">All types</option>
                    <option value="customer" @selected($type === 'customer')>Customer</option>
                    <option value="supplier" @selected($type === 'supplier')>Supplier</option>
                    <option value="both" @selected($type === 'both')>Both</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('ledger.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table ledger-table">
                <thead>
                    <tr>
                        <th scope="col">Party Name</th>
                        <th scope="col">Code</th>
                        <th scope="col">Type</th>
                        <th scope="col" class="text-right">Sales Returns</th>
                        <th scope="col" class="text-right">Purchase Returns</th>
                        <th scope="col" class="text-right">Debit (Dr)</th>
                        <th scope="col" class="text-right">Credit (Cr)</th>
                        <th scope="col" class="text-right">Net Balance</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($parties as $row)
                        <tr>
                            <td><span class="record-name">{{ $row['party']->party_name }}</span></td>
                            <td><code class="record-code">{{ $row['party']->party_code }}</code></td>
                            <td><span class="type-badge">{{ ucfirst($row['party']->party_type) }}</span></td>
                            <td class="text-right numeric">{{ number_format($row['summary']['sales_returns_total'] ?? 0, 2) }}</td>
                            <td class="text-right numeric">{{ number_format($row['summary']['purchase_returns_total'] ?? 0, 2) }}</td>
                            <td class="text-right numeric">{{ number_format($row['summary']['current_receivable'], 2) }}</td>
                            <td class="text-right numeric">{{ number_format($row['summary']['current_payable'], 2) }}</td>
                            <td class="text-right numeric">{{ \App\Services\LedgerService::formatDrCr((float) $row['summary']['net_balance']) }}</td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('ledger.show', $row['party']) }}" class="btn btn-sm btn-outline">Ledger</a>
                                    <a href="{{ route('ledger.statement', $row['party']) }}" class="btn btn-sm btn-outline">Statement</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="table-empty-cell">No parties found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="ledger-table-footer">
            {{ $parties->links('ledger.partials.pagination') }}
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/accounting.js') }}" defer></script>
@endpush
