@extends('layouts.admin')

@section('title', 'General Ledger — ProWave Technologies')
@section('page_title', 'Accounting')
@section('page_subtitle', 'General ledger')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="General Ledger" subtitle="Posted journal lines across all accounts.">
        <x-slot:actions>
            <a href="{{ route('accounting.journals.create') }}" class="btn btn-primary">New Journal</a>
            <a href="{{ route('accounting.dashboard') }}" class="btn btn-outline">Overview</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card ledger-card" aria-label="General ledger">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Journal Lines</h2>
                <p class="card-subtitle">Total debits {{ number_format($totals['debit'], 2) }} · Total credits {{ number_format($totals['credit'], 2) }}</p>
            </div>
            <div class="card-actions">
                <span class="badge {{ $totals['balanced'] ? 'badge-subtle' : 'badge-pending' }}">{{ $totals['balanced'] ? 'Balanced' : 'Out of balance' }}</span>
            </div>
        </div>

        <form method="GET" action="{{ route('accounting.general-ledger') }}" class="ledger-filters" id="ledgerFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="glAccount" class="sr-only">Account</label>
                <select id="glAccount" name="chart_account_id" class="filter-input js-auto-submit">
                    <option value="">All accounts</option>
                    @foreach ($accounts as $account)
                        <option value="{{ $account->id }}" @selected($accountId === $account->id)>{{ $account->code }} — {{ $account->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="glFrom" class="sr-only">From date</label>
                <input type="date" id="glFrom" name="from" class="filter-input" value="{{ $from }}">
            </div>
            <div class="filter-field">
                <label for="glTo" class="sr-only">To date</label>
                <input type="date" id="glTo" name="to" class="filter-input" value="{{ $to }}">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('accounting.general-ledger') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table ledger-table">
                <thead>
                    <tr><th>Date</th><th>Entry</th><th>Account</th><th>Description</th><th class="text-right">Debit</th><th class="text-right">Credit</th></tr>
                </thead>
                <tbody>
                    @forelse ($lines as $line)
                        <tr>
                            <td class="numeric">{{ $line->entry?->entry_date?->format('d M Y') }}</td>
                            <td><code class="record-code">{{ $line->entry?->entry_number }}</code></td>
                            <td>{{ $line->account?->name }}</td>
                            <td>
                                <span class="record-name">{{ $line->entry?->description }}</span>
                                @if ($line->description && $line->description !== $line->entry?->description)
                                    <span class="record-subtitle">{{ $line->description }}</span>
                                @endif
                            </td>
                            <td class="text-right numeric">{{ (float) $line->debit > 0 ? number_format((float) $line->debit, 2) : '—' }}</td>
                            <td class="text-right numeric">{{ (float) $line->credit > 0 ? number_format((float) $line->credit, 2) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="table-empty-cell">No journal lines recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="ledger-table-footer">{{ $lines->links('ledger.partials.pagination') }}</div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/accounting.js') }}" defer></script>
@endpush
