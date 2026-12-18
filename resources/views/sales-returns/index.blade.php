@extends('layouts.admin')

@section('title', 'Sales Returns — ProWave Technologies')
@section('page_title', 'Sales Returns')
@section('page_subtitle', 'Customer returns and credit notes')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/returns.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Sales Returns" subtitle="Record goods returned by customers and post their accounting effects once.">
        <x-slot:actions>
            <a href="{{ route('sales-returns.create') }}" class="btn btn-primary">New sales return</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('returns.partials.flash')

    <section class="card return-card" aria-label="Sales return list">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Sales Returns</h2>
                <p class="card-subtitle">{{ $returns->total() }} return voucher(s)</p>
            </div>
        </div>

        <form method="GET" action="{{ route('sales-returns.index') }}" class="return-filters" role="search">
            <div class="filter-field filter-field--search">
                <label for="returnSearch" class="sr-only">Search returns</label>
                <input type="search" id="returnSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Search return, invoice or customer" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="returnFrom" class="sr-only">From date</label>
                <input type="date" id="returnFrom" name="from" class="filter-input" value="{{ $from }}">
            </div>
            <div class="filter-field">
                <label for="returnTo" class="sr-only">To date</label>
                <input type="date" id="returnTo" name="to" class="filter-input" value="{{ $to }}">
            </div>
            <div class="filter-field">
                <label for="returnStatus" class="sr-only">Status</label>
                <select id="returnStatus" name="status" class="filter-input js-auto-submit">
                    <option value="">All statuses</option>
                    <option value="approved" @selected($status === 'approved')>Approved</option>
                    <option value="cancelled" @selected($status === 'cancelled')>Cancelled</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="returnSettlement" class="sr-only">Settlement</label>
                <select id="returnSettlement" name="settlement" class="filter-input js-auto-submit">
                    <option value="">All settlements</option>
                    <option value="invoice_adjustment" @selected($settlement === 'invoice_adjustment')>Invoice adjustment</option>
                    <option value="customer_credit" @selected($settlement === 'customer_credit')>Customer credit</option>
                    <option value="cash_refund" @selected($settlement === 'cash_refund')>Cash refund</option>
                    <option value="bank_refund" @selected($settlement === 'bank_refund')>Bank refund</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('sales-returns.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table sale-table">
                <thead>
                    <tr>
                        <th>Return No.</th>
                        <th>Invoice</th>
                        <th>Customer</th>
                        <th>Date</th>
                        <th>Settlement</th>
                        <th class="text-right">Return Amount</th>
                        <th>Status</th>
                        <th class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($returns as $return)
                        <tr class="{{ $return->isCancelled() ? 'is-cancelled' : '' }}">
                            <td><a href="{{ route('sales-returns.show', $return) }}" class="record-code">{{ $return->return_number }}</a></td>
                            <td><a href="{{ route('sales.show', $return->sale_id) }}" class="record-code">{{ $return->sale?->invoice_number ?? '—' }}</a></td>
                            <td><span class="record-name">{{ $return->party?->party_name ?? '—' }}</span></td>
                            <td class="numeric">{{ $return->return_date?->format('d M Y') }}</td>
                            <td>{{ $return->settlementLabel() }}</td>
                            <td class="text-right numeric">{{ number_format((float) $return->return_amount, 2) }}</td>
                            <td>
                                <span class="status-badge status-badge--{{ $return->isApproved() ? 'active' : 'inactive' }}">
                                    <span class="status-badge-dot" aria-hidden="true"></span>
                                    {{ ucfirst($return->status) }}
                                </span>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('sales-returns.show', $return) }}" class="btn btn-sm btn-outline">View</a>
                                    @if (! $return->isCancelled())
                                        <a href="{{ route('sales-returns.edit', $return) }}" class="btn btn-sm btn-outline">Edit</a>
                                        <form method="POST" action="{{ route('sales-returns.cancel', $return) }}" id="cancel-return-{{ $return->id }}">
                                            @csrf
                                            <button type="button" class="btn btn-sm btn-danger js-cancel-return"
                                                    data-form="cancel-return-{{ $return->id }}"
                                                    data-number="{{ $return->return_number }}">Cancel</button>
                                        </form>
                                    @endif
                                    <a href="{{ route('sales-returns.print', $return) }}" class="btn btn-sm btn-outline" target="_blank" rel="noopener">Print</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No sales returns found"
                                    :description="$hasFilters ? 'Try different filters or reset them.' : 'Record a return against a confirmed sale invoice.'"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="sale-table-footer">
            {{ $returns->links('returns.partials.pagination') }}
        </div>
    </section>

    @include('returns.partials.cancel-modal')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/returns.js') }}" defer></script>
@endpush
