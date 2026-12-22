@extends('layouts.admin')

@section('title', 'Reports & Analytics — ProWave Technologies')
@section('page_title', 'Reports & Analytics')
@section('page_subtitle', 'Real-time business reporting over sales, purchases, stock, payments and ledger')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/reports.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Reports & Analytics" subtitle="Reports built from your actual ProWave Technologies records.">
        <x-slot:actions>
            <span class="badge badge-subtle">{{ $range['label'] ?? 'This Month' }}</span>
        </x-slot:actions>
    </x-admin.page-header>

    {{-- Date filters --}}
    <form class="report-filters" method="GET" action="{{ route('reports.index') }}" aria-label="Dashboard date filters">
        <div class="report-filters-row">
            <div class="field field-period">
                <label class="field-label" for="period">Period</label>
                <select name="period" id="period" class="field-input" data-auto-submit>
                    @php
                        $periods = ['today'=>'Today','yesterday'=>'Yesterday','this_week'=>'This Week','this_month'=>'This Month','last_month'=>'Last Month','this_year'=>'This Year','custom'=>'Custom Date Range'];
                    @endphp
                    @foreach ($periods as $value => $label)
                        <option value="{{ $value }}" @selected(($period ?? 'this_month') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field field-date" data-custom-dates @if (($period ?? '') !== 'custom') hidden @endif>
                <label class="field-label" for="from">Start Date</label>
                <input type="date" name="from" id="from" class="field-input" value="{{ $from }}">
            </div>
            <div class="field field-date" data-custom-dates @if (($period ?? '') !== 'custom') hidden @endif>
                <label class="field-label" for="to">End Date</label>
                <input type="date" name="to" id="to" class="field-input" value="{{ $to }}">
            </div>
            @if (($period ?? 'this_month') !== 'custom')
                <input type="hidden" name="from" value="{{ $from }}">
                <input type="hidden" name="to" value="{{ $to }}">
            @endif
            <div class="field field-actions">
                <button type="submit" class="btn btn-primary">Apply</button>
            </div>
        </div>
    </form>

    {{-- KPI cards --}}
    <section class="dashboard-section" aria-label="Key metrics">
        <div class="kpi-grid kpi-grid--eight report-kpi-grid">
            <x-admin.kpi-card label="Total Sales" tone="blue" :value="number_format($cards['total_sales'], 2)" note="Confirmed invoices in period" status="Sales">
                <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/></svg></x-slot:icon>
            </x-admin.kpi-card>

            <x-admin.kpi-card label="Total Purchases" tone="indigo" :value="number_format($cards['total_purchases'], 2)" note="Confirmed bills in period" status="Purchases">
                <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg></x-slot:icon>
            </x-admin.kpi-card>

            <x-admin.kpi-card label="Total Profit" tone="emerald" :value="$cards['profit_reliable'] ? number_format($cards['total_profit'], 2) : 'Incomplete'" :note="$cards['profit_reliable'] ? 'Net profit estimate' : 'Insufficient reliable cost/expense data'" status="Finance">
                <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m7 14 4-4 4 4 5-5"/></svg></x-slot:icon>
            </x-admin.kpi-card>

            <x-admin.kpi-card label="Total Debit (Dr)" tone="amber" :value="number_format($cards['total_receivables'], 2)" note="Customers owe you" status="Ledger">
                <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></x-slot:icon>
            </x-admin.kpi-card>

            <x-admin.kpi-card label="Total Credit (Cr)" tone="rose" :value="number_format($cards['total_payables'], 2)" note="You owe suppliers" status="Ledger">
                <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg></x-slot:icon>
            </x-admin.kpi-card>

            <x-admin.kpi-card label="Cash Balance" tone="blue" :value="number_format($cards['cash_balance'], 2)" note="Cash accounts" status="Payments">
                <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/></svg></x-slot:icon>
            </x-admin.kpi-card>

            <x-admin.kpi-card label="Bank Balance" tone="sky" :value="number_format($cards['bank_balance'], 2)" note="Bank accounts" status="Payments">
                <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/></svg></x-slot:icon>
            </x-admin.kpi-card>

            <x-admin.kpi-card label="Total Stock Value" tone="emerald" :value="number_format($cards['total_stock_value'], 2)" note="Weighted average cost" status="Stock">
                <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14a9 3 0 0 0 18 0V5"/><path d="M3 12a9 3 0 0 0 18 0"/></svg></x-slot:icon>
            </x-admin.kpi-card>

            <x-admin.kpi-card label="Low Stock Products" tone="amber" :value="number_format($cards['low_stock'], 0)" note="At/below minimum" status="Stock">
                <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></x-slot:icon>
            </x-admin.kpi-card>

            <x-admin.kpi-card label="Out of Stock Products" tone="rose" :value="number_format($cards['out_of_stock'], 0)" note="Zero on hand" status="Stock">
                <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg></x-slot:icon>
            </x-admin.kpi-card>
        </div>
    </section>

    {{-- Report catalogue --}}
    <section class="dashboard-section" aria-label="Report catalogue">
        @foreach ($groups as $group => $reports)
            <div class="report-group">
                <h2 class="report-group-title">{{ $group }}</h2>
                <div class="report-card-grid">
                    @foreach ($reports as $key => $meta)
                        <a href="{{ route('reports.show', $key) }}" class="report-card">
                            <span class="report-card-title">{{ $meta['title'] }}</span>
                            <span class="report-card-desc">View report &amp; export CSV</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach
    </section>

    <p class="report-footnote">
        <strong>Notes:</strong> Cancelled sales/purchases are excluded. Stock value uses the existing <em>weighted-average cost</em> method (never sale price).
        Sales Return / Purchase Return reports are only available if a return module exists —
        Sales returns available: <strong>{{ $cards['sales_returns_available'] ? 'yes' : 'no' }}</strong>,
        Purchase returns available: <strong>{{ $cards['purchase_returns_available'] ? 'yes' : 'no' }}</strong>.
        Profit &amp; Loss is shown only with reliable cost data and is flagged incomplete otherwise.
    </p>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/reports.js') }}" defer></script>
@endpush
