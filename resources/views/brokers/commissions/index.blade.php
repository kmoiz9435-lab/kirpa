@extends('layouts.admin')

@section('title', 'Broker Commissions — ProWave Technologies')
@section('page_title', 'Brokers')
@section('page_subtitle', 'Earned & manual commissions')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/brokers.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Broker Commissions" subtitle="Commissions automatically generated from Sales & Purchases or entered manually.">
        <x-slot:actions>
            <a href="{{ route('brokers.index') }}" class="btn btn-outline">&larr; All Brokers</a>
            <a href="{{ route('brokers.payments.create') }}" class="btn btn-outline">Pay Commission</a>
            <a href="{{ route('brokers.commissions.create') }}" class="btn btn-primary">+ Manual Commission</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('brokers.partials.flash')

    <section class="broker-ledger-summary" aria-label="Filtered commission totals">
        <div class="broker-ledger-item"><span>Total Commission (Confirmed)</span><strong>{{ number_format($totals['total'], 2) }}</strong></div>
        <div class="broker-ledger-item"><span>Paid Against Commissions</span><strong>{{ number_format($totals['paid'], 2) }}</strong></div>
        <div class="broker-ledger-item broker-ledger-item--payable"><span>Remaining Due</span><strong>{{ number_format($totals['due'], 2) }}</strong></div>
        <div class="broker-ledger-item"><span>Matching Records</span><strong>{{ $commissions->total() }}</strong></div>
    </section>

    <section class="card party-card" aria-label="Commission list">
        <form method="GET" action="{{ route('brokers.commissions.index') }}" class="party-filters js-filter-form" role="search">
            <div class="filter-field filter-field--search">
                <label for="commSearch" class="sr-only">Search commissions</label>
                <input type="search" id="commSearch" name="search" class="filter-input" value="{{ $search }}" placeholder="Search COM #, invoice #, or broker" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="commBroker" class="sr-only">Broker</label>
                <select id="commBroker" name="broker_id" class="filter-input js-auto-submit">
                    <option value="">All brokers</option>
                    @foreach ($brokers as $b)
                        <option value="{{ $b->id }}" @selected($brokerId === $b->id)>{{ $b->broker_name }} ({{ $b->broker_code }})</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="commSource" class="sr-only">Source</label>
                <select id="commSource" name="source_type" class="filter-input js-auto-submit">
                    <option value="">All sources</option>
                    <option value="sale" @selected($sourceType === 'sale')>Sale</option>
                    <option value="purchase" @selected($sourceType === 'purchase')>Purchase</option>
                    <option value="manual" @selected($sourceType === 'manual')>Manual</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="commPayStatus" class="sr-only">Payment status</label>
                <select id="commPayStatus" name="payment_status" class="filter-input js-auto-submit">
                    <option value="">All payment statuses</option>
                    <option value="unpaid" @selected($paymentStatus === 'unpaid')>Unpaid</option>
                    <option value="partial" @selected($paymentStatus === 'partial')>Partial</option>
                    <option value="paid" @selected($paymentStatus === 'paid')>Paid</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="commFrom" class="sr-only">From</label>
                <input type="date" id="commFrom" name="from" class="filter-input" value="{{ $from }}">
            </div>
            <div class="filter-field">
                <label for="commTo" class="sr-only">To</label>
                <input type="date" id="commTo" name="to" class="filter-input" value="{{ $to }}">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('brokers.commissions.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table party-table broker-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Comm #</th>
                        <th scope="col">Broker</th>
                        <th scope="col">Source</th>
                        <th scope="col" class="text-right">Deal Amount</th>
                        <th scope="col" class="text-right">Commission</th>
                        <th scope="col" class="text-right">Paid</th>
                        <th scope="col" class="text-right">Due</th>
                        <th scope="col">Status</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($commissions as $commission)
                        <tr>
                            <td class="numeric">{{ $commission->commission_date?->format('d M Y') }}</td>
                            <td><a href="{{ route('brokers.commissions.show', $commission) }}" class="record-code">{{ $commission->commission_number }}</a></td>
                            <td>
                                <a href="{{ route('brokers.show', $commission->broker) }}" class="record-name">{{ $commission->broker?->broker_name ?? '—' }}</a>
                            </td>
                            <td>
                                {{ $commission->sourceLabel() }}
                                @if ($commission->sale)
                                    · <a href="{{ route('sales.show', $commission->sale) }}" class="record-code">{{ $commission->sale->invoice_number }}</a>
                                @elseif ($commission->purchase)
                                    · <a href="{{ route('purchases.show', $commission->purchase) }}" class="record-code">{{ $commission->purchase->invoice_number }}</a>
                                @endif
                            </td>
                            <td class="text-right numeric">{{ number_format((float) $commission->deal_amount, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $commission->commission_amount, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $commission->paid_amount, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $commission->due_amount, 2) }}</td>
                            <td>
                                @if ($commission->isCancelled())
                                    <span class="status-badge status-badge--inactive">Cancelled</span>
                                @else
                                    <span class="pay-badge pay-badge--{{ $commission->payment_status }}">{{ ucfirst($commission->payment_status) }}</span>
                                @endif
                            </td>
                            <td>
                                <a href="{{ route('brokers.commissions.show', $commission) }}" class="btn btn-sm btn-outline">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="table-empty-cell">
                                <x-admin.empty-state title="No commissions found" description="Commissions appear automatically when a broker is attached to a Sale or Purchase." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="party-table-footer">
            {{ $commissions->links('brokers.partials.pagination') }}
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/brokers.js') }}" defer></script>
@endpush
