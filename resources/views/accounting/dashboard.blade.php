@extends('layouts.admin')

@section('title', 'Accounting Overview — ProWave Technologies')
@section('page_title', 'Accounting')
@section('page_subtitle', 'Financial overview')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Accounting Overview" subtitle="Real figures from parties, invoices, payments and accounts.">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('ledger.index') }}" class="btn btn-primary">Party Ledgers</a>
                <a href="{{ route('accounting.trial-balance') }}" class="btn btn-outline">Trial Balance</a>
                <a href="{{ route('accounting.chart.index') }}" class="btn btn-outline">Chart of Accounts</a>
                <a href="{{ route('accounting.journals.create') }}" class="btn btn-outline">New Journal</a>
                <a href="{{ route('accounting.general-ledger') }}" class="btn btn-outline">General Ledger</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('ledger.partials.flash')

    <section class="accounting-kpi-grid" aria-label="Accounting summary">
        <x-admin.kpi-card label="Total Debit (Dr)" :value="number_format($totals['receivables'], 2)" note="Confirmed sales and opening balances" tone="blue" />
        <x-admin.kpi-card label="Total Credit (Cr)" :value="number_format($totals['payables'], 2)" note="Confirmed purchases and opening balances" tone="rose" />
        <x-admin.kpi-card label="Total Cash Balance" :value="number_format($totals['cash'], 2)" note="Cash accounts" tone="emerald" />
        <x-admin.kpi-card label="Total Bank Balance" :value="number_format($totals['bank'], 2)" note="Bank accounts" tone="indigo" />
        <x-admin.kpi-card label="Total Sales" :value="number_format($totals['sales'], 2)" note="Confirmed sale invoices" tone="sky" />
        <x-admin.kpi-card label="Total Purchases" :value="number_format($totals['purchases'], 2)" note="Confirmed purchase invoices" tone="amber" />
        <x-admin.kpi-card label="Total Customer Payments" :value="number_format($totals['received'], 2)" note="Recorded customer receipts" tone="emerald" />
        <x-admin.kpi-card label="Total Supplier Payments" :value="number_format($totals['paid'], 2)" note="Recorded supplier payments" tone="slate" />
    </section>

    <section class="card ledger-card" aria-label="Journal balance">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Double-Entry Check</h2>
                <p class="card-subtitle">Total debits must equal total credits across all posted journals.</p>
            </div>
            <div class="card-actions">
                <span class="badge {{ $journalTotals['balanced'] ? 'badge-subtle' : 'badge-pending' }}">{{ $journalTotals['balanced'] ? 'Balanced' : 'Out of balance' }}</span>
            </div>
        </div>
        <div class="card-body">
            <dl class="detail-grid">
                <div><dt>Total journal debits</dt><dd>{{ number_format($journalTotals['debit'], 2) }}</dd></div>
                <div><dt>Total journal credits</dt><dd>{{ number_format($journalTotals['credit'], 2) }}</dd></div>
            </dl>
        </div>
    </section>

    <section class="card ledger-card" aria-label="Party balances">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Party Balances</h2>
                <p class="card-subtitle">Live party Debit (Dr) &amp; Credit (Cr) balances from transactions.</p>
            </div>
            <div class="card-actions">
                <a href="{{ route('ledger.index') }}" class="card-link">All Party Ledgers</a>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table ledger-table">
                <thead>
                    <tr><th>Party</th><th>Type</th><th class="text-right">Debit (Dr)</th><th class="text-right">Credit (Cr)</th><th class="text-right">Net Balance</th><th class="col-actions">Actions</th></tr>
                </thead>
                <tbody>
                    @forelse ($parties as $row)
                        @php $p = $row['party']; $sum = $row['summary']; @endphp
                        <tr>
                            <td><span class="record-name">{{ $p->party_name }}</span></td>
                            <td>{{ ucfirst($p->party_type) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $sum['current_receivable'], 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $sum['current_payable'], 2) }}</td>
                            <td class="text-right numeric"><strong>{{ \App\Services\LedgerService::formatDrCr((float) $sum['net_balance']) }}</strong></td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('ledger.show', $p) }}" class="btn btn-sm btn-outline">Ledger</a>
                                    <a href="{{ route('ledger.statement', $p) }}" class="btn btn-sm btn-outline">Statement</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="table-empty-cell">No parties yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/accounting.js') }}" defer></script>
@endpush
