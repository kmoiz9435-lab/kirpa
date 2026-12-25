@extends('layouts.admin')

@section('title', 'Purchases — ProWave Technologies')
@section('page_title', 'Purchases')
@section('page_subtitle', 'Supplier invoices and stock receipts')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Purchases" subtitle="Record supplier invoices, payments and stock receipts.">
        <x-slot:actions>
            <a href="{{ route('purchases.create') }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="12" y1="5" x2="12" y2="19" />
                    <line x1="5" y1="12" x2="19" y2="12" />
                </svg>
                <span>New Purchase</span>
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('purchases.partials.flash')

    <section class="card purchase-card" aria-label="Purchase list">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Purchases</h2>
                <p class="card-subtitle">{{ $purchases->total() }} purchase invoice{{ $purchases->total() === 1 ? '' : 's' }}</p>
            </div>
            <div class="card-actions"><span class="badge badge-subtle">Trading</span></div>
        </div>

        <form method="GET" action="{{ route('purchases.index') }}" class="purchase-filters" id="purchaseFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="purchaseSearch" class="sr-only">Search purchases</label>
                <svg class="filter-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8" />
                    <line x1="21" y1="21" x2="16.65" y2="16.65" />
                </svg>
                <input type="search" id="purchaseSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Search invoice or supplier" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="dateFrom" class="sr-only">From date</label>
                <input type="date" id="dateFrom" name="from" class="filter-input" value="{{ $from }}">
            </div>
            <div class="filter-field">
                <label for="dateTo" class="sr-only">To date</label>
                <input type="date" id="dateTo" name="to" class="filter-input" value="{{ $to }}">
            </div>
            <div class="filter-field">
                <label for="paymentStatusFilter" class="sr-only">Payment status</label>
                <select id="paymentStatusFilter" name="payment_status" class="filter-input js-auto-submit">
                    <option value="">All payments</option>
                    <option value="paid" @selected($paymentStatus === 'paid')>Paid</option>
                    <option value="partial" @selected($paymentStatus === 'partial')>Partial</option>
                    <option value="unpaid" @selected($paymentStatus === 'unpaid')>Unpaid</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="purchaseStatusFilter" class="sr-only">Purchase status</label>
                <select id="purchaseStatusFilter" name="status" class="filter-input js-auto-submit">
                    <option value="">All statuses</option>
                    <option value="confirmed" @selected($status === 'confirmed')>Confirmed</option>
                    <option value="cancelled" @selected($status === 'cancelled')>Cancelled</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('purchases.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table purchase-table">
                <thead>
                    <tr>
                        <th scope="col">Invoice Number</th>
                        <th scope="col">Supplier</th>
                        <th scope="col">Date</th>
                        <th scope="col" class="text-right">Total</th>
                        <th scope="col" class="text-right">Paid</th>
                        <th scope="col" class="text-right">Due</th>
                        <th scope="col">Purchase Status</th>
                        <th scope="col">Created By</th>
                        <th scope="col" class="col-actions text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($purchases as $purchase)
                        <tr class="{{ $purchase->isCancelled() ? 'is-cancelled' : '' }}">
                            <td><a href="{{ route('purchases.show', $purchase) }}" class="record-code">{{ $purchase->invoice_number }}</a></td>
                            <td>
                                <span class="record-name">{{ $purchase->party?->party_name ?? '—' }}</span>
                            </td>
                            <td class="numeric">
                                {{ $purchase->purchase_date?->format('d M Y') }}
                                @if ($dueState = \App\Services\PaymentReminderService::describeDueState($purchase))
                                    <span class="record-subtitle">Due {{ $purchase->due_date->format('d M') }} &middot; {{ $dueState['badge'] }}</span>
                                @endif
                            </td>
                            <td class="text-right numeric">{{ number_format((float) $purchase->grand_total, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $purchase->paid_amount, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $purchase->due_amount, 2) }}</td>
                            <td>
                                <span class="status-badge status-badge--{{ $purchase->status === 'confirmed' ? 'active' : 'inactive' }}">
                                    <span class="status-badge-dot" aria-hidden="true"></span>
                                    {{ ucfirst($purchase->status) }}
                                </span>
                            </td>
                            <td>
                                <span class="record-name">{{ $purchase->user?->name ?? '—' }}</span>
                            </td>
                            <td class="text-right" style="white-space: nowrap;">
                                <details class="purchase-action-menu" style="position: relative; display: inline-block; text-align: left;">
                                    <summary class="btn btn-sm btn-outline" style="list-style: none; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;">
                                        Actions <span aria-hidden="true" style="font-size: 10px;">&#9662;</span>
                                    </summary>
                                    <div style="position: absolute; right: 0; top: calc(100% + 4px); z-index: 30; min-width: 120px; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; box-shadow: 0 8px 20px rgba(15,23,42,0.12); padding: 4px; display: flex; flex-direction: column; gap: 2px;">
                                        <a href="{{ route('purchases.show', $purchase) }}" class="btn btn-sm btn-outline" style="border: 0; justify-content: flex-start; width: 100%;">View</a>
                                        @if (! $purchase->isCancelled())
                                            <a href="{{ route('purchases.edit', $purchase) }}" class="btn btn-sm btn-outline" style="border: 0; justify-content: flex-start; width: 100%;">Edit</a>
                                            <form id="cancel-purchase-{{ $purchase->id }}" method="POST" action="{{ route('purchases.cancel', $purchase) }}" style="margin: 0;">
                                                @csrf
                                                <button type="button" class="btn btn-sm btn-danger js-cancel-purchase"
                                                        style="border: 0; background: transparent; color: #b91c1c; justify-content: flex-start; width: 100%;"
                                                        data-form="cancel-purchase-{{ $purchase->id }}"
                                                        data-invoice="{{ $purchase->invoice_number }}">Cancel</button>
                                            </form>
                                        @endif
                                        <a href="{{ route('purchases.print', $purchase) }}" class="btn btn-sm btn-outline" style="border: 0; justify-content: flex-start; width: 100%;" target="_blank" rel="noopener">Print</a>
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No purchase invoices found"
                                    :description="$hasFilters ? 'Try different filters or reset them.' : 'Record your first supplier purchase to receive stock into inventory.'"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="purchase-table-footer">
            {{ $purchases->links('purchases.partials.pagination') }}
        </div>
    </section>

    @include('purchases.partials.cancel-modal')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/purchases.js') }}" defer></script>
@endpush
