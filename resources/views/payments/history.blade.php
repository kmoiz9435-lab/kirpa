@extends('layouts.admin')

@section('title', 'Payment History — ProWave Technologies')
@section('page_title', 'Payments')
@section('page_subtitle', 'Transaction history')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/payments.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Payment History" subtitle="Every recorded receipt and supplier payment.">
        <x-slot:actions>
            <a href="{{ route('payments.receipts.create') }}" class="btn btn-primary">Receive Payment</a>
            <a href="{{ route('payments.outgoing.create') }}" class="btn btn-outline">Make Payment</a>
            <a href="{{ route('payments.dashboard') }}" class="btn btn-outline">Dashboard</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('payments.partials.flash')

    <section class="card payment-card" aria-label="Payment history">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Transactions</h2>
                <p class="card-subtitle">{{ $history->total() }} transaction(s)</p>
            </div>
        </div>

        <form method="GET" action="{{ route('payments.history') }}" class="payment-filters" id="paymentFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="paymentSearch" class="sr-only">Search transactions</label>
                <input type="search" id="paymentSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Party, number or reference" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="paymentType" class="sr-only">Type</label>
                <select id="paymentType" name="type" class="filter-input js-auto-submit">
                    <option value="">All types</option>
                    <option value="received" @selected($type === 'received')>Received</option>
                    <option value="paid" @selected($type === 'paid')>Paid</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="paymentMethod" class="sr-only">Method</label>
                <select id="paymentMethod" name="method" class="filter-input js-auto-submit">
                    <option value="">All methods</option>
                    <option value="cash" @selected($method === 'cash')>Cash</option>
                    <option value="bank_transfer" @selected($method === 'bank_transfer')>Bank Transfer</option>
                    <option value="cheque" @selected($method === 'cheque')>Cheque</option>
                    <option value="online" @selected($method === 'online')>Online</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="paymentAccount" class="sr-only">Account</label>
                <select id="paymentAccount" name="account_id" class="filter-input js-auto-submit">
                    <option value="">All accounts</option>
                    @foreach ($accounts as $account)
                        <option value="{{ $account->id }}" @selected($accountId === $account->id)>{{ $account->account_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="paymentFrom" class="sr-only">From date</label>
                <input type="date" id="paymentFrom" name="from" class="filter-input" value="{{ $from }}">
            </div>
            <div class="filter-field">
                <label for="paymentTo" class="sr-only">To date</label>
                <input type="date" id="paymentTo" name="to" class="filter-input" value="{{ $to }}">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('payments.history') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table payment-table">
                <thead>
                    <tr>
                        <th scope="col">Transaction Number</th>
                        <th scope="col">Date</th>
                        <th scope="col">Party Name</th>
                        <th scope="col">Transaction Type</th>
                        <th scope="col">Payment Method</th>
                        <th scope="col">Account</th>
                        <th scope="col" class="text-right">Amount</th>
                        <th scope="col">Reference</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($history as $row)
                        <tr>
                            <td><code class="record-code">{{ $row['number'] }}</code></td>
                            <td class="numeric">{{ $row['date'] }}</td>
                            <td>{{ $row['party'] }}</td>
                            <td><span class="type-badge type-badge--{{ $row['direction'] }}">{{ $row['type'] === 'received' ? 'Received' : 'Paid' }}</span></td>
                            <td>{{ str_replace('_', ' ', ucfirst($row['method'])) }}</td>
                            <td>{{ $row['account'] }}</td>
                            <td class="text-right numeric">{{ number_format($row['amount'], 2) }}</td>
                            <td>{{ $row['reference'] ?: '—' }}</td>
                            <td><span class="status-badge status-badge--active">{{ ucfirst($row['status']) }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No transactions found"
                                    :description="$hasFilters ? 'Try different filters or reset them.' : 'Receipts and supplier payments will appear here.'"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="payment-table-footer">
            {{ $history->links('payments.partials.pagination') }}
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/payments.js') }}" defer></script>
@endpush
