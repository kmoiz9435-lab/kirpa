@extends('layouts.admin')

@section('title', 'Due & Upcoming Payments — ProWave Technologies')
@section('page_title', 'Payments')
@section('page_subtitle', 'Due & upcoming payment reminders')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/payments.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Due &amp; Upcoming Payments" subtitle="Complete list of unpaid and partially paid invoices with due dates.">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('payments.receipts.create') }}" class="btn btn-primary">Receive Payment</a>
                <a href="{{ route('payments.outgoing.create') }}" class="btn btn-outline">Make Payment</a>
                <a href="{{ route('payments.history') }}" class="btn btn-outline">Payment History</a>
                <a href="{{ route('payments.dashboard') }}" class="btn btn-outline">Dashboard</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('payments.partials.flash')

    <section class="payment-kpi-grid" aria-label="Due summary">
        <x-admin.kpi-card label="Overdue" :value="(string) $reminders['overdue_count']" note="Past due date" tone="rose" />
        <x-admin.kpi-card label="Due Today" :value="(string) $reminders['due_today_count']" note="Due today" tone="amber" />
        <x-admin.kpi-card label="Upcoming" :value="(string) $reminders['upcoming_count']" :note="$filters['horizon'] === 'all' ? 'All future scheduled' : 'Next 7 days'" tone="blue" />
        <x-admin.kpi-card label="Credit Due (Cr)" :value="number_format((float) $reminders['payable_total'], 2)" note="To suppliers" tone="indigo" />
        <x-admin.kpi-card label="Debit Due (Dr)" :value="number_format((float) $reminders['receivable_total'], 2)" note="From customers" tone="emerald" />
    </section>

    <section class="card payment-card" aria-label="Payment dues list">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Payment Reminders List</h2>
                <p class="card-subtitle">{{ $dues->total() }} matching invoice(s)</p>
            </div>
        </div>

        <form method="GET" action="{{ route('payments.dues') }}" class="payment-filters" id="paymentDuesFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="duesSearch" class="sr-only">Search invoice or party</label>
                <input type="search" id="duesSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $filters['search'] }}" placeholder="Invoice number or party name" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="duesType" class="sr-only">Type</label>
                <select id="duesType" name="type" class="filter-input js-auto-submit">
                    <option value="">All types</option>
                    <option value="payable" @selected($filters['type'] === 'payable')>Payable (Supplier)</option>
                    <option value="receivable" @selected($filters['type'] === 'receivable')>Receivable (Customer)</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="duesStatus" class="sr-only">Status</label>
                <select id="duesStatus" name="status" class="filter-input js-auto-submit">
                    <option value="">All statuses</option>
                    <option value="overdue" @selected($filters['status'] === 'overdue')>Overdue</option>
                    <option value="due_today" @selected($filters['status'] === 'due_today')>Due Today</option>
                    <option value="upcoming" @selected($filters['status'] === 'upcoming')>Upcoming</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="duesHorizon" class="sr-only">Range</label>
                <select id="duesHorizon" name="horizon" class="filter-input js-auto-submit">
                    <option value="7" @selected($filters['horizon'] === '7')>Due &amp; Next 7 Days</option>
                    <option value="all" @selected($filters['horizon'] === 'all')>All Scheduled Dues</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-outline btn-sm">Filter</button>
                @if ($filters['search'] !== '' || $filters['type'] || $filters['status'] || $filters['horizon'] === 'all')
                    <a href="{{ route('payments.dues') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table payment-table">
                <thead>
                    <tr>
                        <th scope="col">Type</th>
                        <th scope="col">Invoice</th>
                        <th scope="col">Party</th>
                        <th scope="col">Due Date</th>
                        <th scope="col" class="text-right">Due Amount</th>
                        <th scope="col">Status</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($dues as $rem)
                        <tr>
                            <td><span class="type-badge type-badge--{{ $rem['type'] === 'receivable' ? 'in' : 'out' }}">{{ $rem['type'] === 'payable' ? 'Payable' : 'Receivable' }}</span></td>
                            <td><a href="{{ $rem['invoice_url'] }}" class="record-code">{{ $rem['invoice_number'] }}</a></td>
                            <td>{{ $rem['party_name'] }}</td>
                            <td class="numeric">{{ $rem['due_date_label'] }}</td>
                            <td class="text-right numeric"><strong>{{ number_format((float) $rem['due_amount'], 2) }}</strong></td>
                            <td>
                                <span class="stock-badge stock-badge--{{ $rem['status'] === 'overdue' ? 'out' : ($rem['status'] === 'due_today' ? 'low' : 'in') }}">
                                    {{ $rem['badge'] }}
                                </span>
                            </td>
                            <td><a href="{{ $rem['action_url'] }}" class="btn btn-outline btn-sm">{{ $rem['action_label'] }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="table-empty-cell">No due or upcoming payment reminders match your filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('payments.partials.pagination', ['paginator' => $dues])
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/payments.js') }}" defer></script>
@endpush
