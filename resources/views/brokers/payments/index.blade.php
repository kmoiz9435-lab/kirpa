@extends('layouts.admin')

@section('title', 'Broker Payouts — ProWave Technologies')
@section('page_title', 'Brokers')
@section('page_subtitle', 'Commission payout history')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/brokers.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Broker Payouts" subtitle="Commission settlements paid out from Cash and Bank accounts.">
        <x-slot:actions>
            <a href="{{ route('brokers.index') }}" class="btn btn-outline">&larr; All Brokers</a>
            <a href="{{ route('brokers.commissions.index') }}" class="btn btn-outline">Commissions</a>
            <a href="{{ route('brokers.payments.create') }}" class="btn btn-primary">+ Pay Commission</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('brokers.partials.flash')

    <section class="broker-ledger-summary" aria-label="Payout totals">
        <div class="broker-ledger-item"><span>Total Paid (Completed)</span><strong>{{ number_format($totalCompleted, 2) }}</strong></div>
        <div class="broker-ledger-item"><span>Matching Vouchers</span><strong>{{ $payments->total() }}</strong></div>
    </section>

    <section class="card party-card" aria-label="Broker payments list">
        <form method="GET" action="{{ route('brokers.payments.index') }}" class="party-filters js-filter-form" role="search">
            <div class="filter-field filter-field--search">
                <label for="paySearch" class="sr-only">Search payouts</label>
                <input type="search" id="paySearch" name="search" class="filter-input" value="{{ $search }}" placeholder="Search voucher #, reference, or broker" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="payBroker" class="sr-only">Broker</label>
                <select id="payBroker" name="broker_id" class="filter-input js-auto-submit">
                    <option value="">All brokers</option>
                    @foreach ($brokers as $b)
                        <option value="{{ $b->id }}" @selected($brokerId === $b->id)>{{ $b->broker_name }} ({{ $b->broker_code }})</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="payAccount" class="sr-only">Account</label>
                <select id="payAccount" name="account_id" class="filter-input js-auto-submit">
                    <option value="">All accounts</option>
                    @foreach ($accounts as $acc)
                        <option value="{{ $acc->id }}" @selected($accountId === $acc->id)>{{ $acc->account_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="payStatus" class="sr-only">Status</label>
                <select id="payStatus" name="status" class="filter-input js-auto-submit">
                    <option value="">All statuses</option>
                    <option value="completed" @selected($status === 'completed')>Completed</option>
                    <option value="cancelled" @selected($status === 'cancelled')>Cancelled</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="payFrom" class="sr-only">From</label>
                <input type="date" id="payFrom" name="from" class="filter-input" value="{{ $from }}">
            </div>
            <div class="filter-field">
                <label for="payTo" class="sr-only">To</label>
                <input type="date" id="payTo" name="to" class="filter-input" value="{{ $to }}">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('brokers.payments.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table party-table broker-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Voucher #</th>
                        <th scope="col">Broker</th>
                        <th scope="col">Method</th>
                        <th scope="col">Account</th>
                        <th scope="col">Reference</th>
                        <th scope="col" class="text-right">Amount</th>
                        <th scope="col">Status</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($payments as $payment)
                        <tr>
                            <td class="numeric">{{ $payment->payment_date?->format('d M Y') }}</td>
                            <td><a href="{{ route('brokers.payments.show', $payment) }}" class="record-code">{{ $payment->transaction_number }}</a></td>
                            <td><a href="{{ route('brokers.show', $payment->broker) }}" class="record-name">{{ $payment->broker?->broker_name ?? '—' }}</a></td>
                            <td>{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</td>
                            <td>{{ $payment->account?->account_name ?? '—' }}</td>
                            <td>{{ $payment->reference ?: '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $payment->amount, 2) }}</td>
                            <td>
                                <span class="status-badge status-badge--{{ $payment->isCompleted() ? 'active' : 'inactive' }}">{{ ucfirst($payment->status) }}</span>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('brokers.payments.show', $payment) }}" class="btn btn-sm btn-outline">View</a>
                                    <a href="{{ route('brokers.payments.print', $payment) }}" class="btn btn-sm btn-outline" target="_blank" rel="noopener">Print</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="table-empty-cell">
                                <x-admin.empty-state title="No broker payouts found" description="Record a payout to settle commissions owed to a broker." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="party-table-footer">
            {{ $payments->links('brokers.partials.pagination') }}
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/brokers.js') }}" defer></script>
@endpush
