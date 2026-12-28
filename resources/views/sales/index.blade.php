@extends('layouts.admin')

@section('title', 'Sales � ProWave Technologies')
@section('page_title', 'Sales')
@section('page_subtitle', 'Customer invoices and stock dispatch')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}?v={{ filemtime(public_path('assets/css/sales.css')) }}">
@endpush

@section('content')
    <x-admin.page-header title="Sales" subtitle="Record customer invoices, payments and stock dispatch.">
        <x-slot:actions>
            <a href="{{ route('sales.create') }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="12" y1="5" x2="12" y2="19" />
                    <line x1="5" y1="12" x2="19" y2="12" />
                </svg>
                <span>New Sale</span>
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('sales.partials.flash')

    <section class="card sale-card" aria-label="Sale list">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Sales</h2>
                <p class="card-subtitle">{{ $sales->total() }} sale invoice{{ $sales->total() === 1 ? '' : 's' }}</p>
            </div>
            <div class="card-actions"><span class="badge badge-subtle">Trading</span></div>
        </div>

        <form method="GET" action="{{ route('sales.index') }}" class="sale-filters" id="saleFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="saleSearch" class="sr-only">Search sales</label>
                <svg class="filter-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8" />
                    <line x1="21" y1="21" x2="16.65" y2="16.65" />
                </svg>
                <input type="search" id="saleSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Search invoice or customer" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="saleDateFrom" class="sr-only">From date</label>
                <input type="date" id="saleDateFrom" name="from" class="filter-input" value="{{ $from }}">
            </div>
            <div class="filter-field">
                <label for="saleDateTo" class="sr-only">To date</label>
                <input type="date" id="saleDateTo" name="to" class="filter-input" value="{{ $to }}">
            </div>
            <div class="filter-field">
                <label for="salePaymentFilter" class="sr-only">Payment status</label>
                <select id="salePaymentFilter" name="payment_status" class="filter-input js-auto-submit">
                    <option value="">All payments</option>
                    <option value="paid" @selected($paymentStatus === 'paid')>Paid</option>
                    <option value="partial" @selected($paymentStatus === 'partial')>Partial</option>
                    <option value="unpaid" @selected($paymentStatus === 'unpaid')>Unpaid</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="saleStatusFilter" class="sr-only">Sale status</label>
                <select id="saleStatusFilter" name="status" class="filter-input js-auto-submit">
                    <option value="">All statuses</option>
                    <option value="confirmed" @selected($status === 'confirmed')>Confirmed</option>
                    <option value="cancelled" @selected($status === 'cancelled')>Cancelled</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('sales.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive sale-table-wrap" tabindex="0" id="saleTableWrap">
            <table class="data-table sale-table">
                <thead>
                    <tr>
                        <th scope="col" class="col-invoice">Invoice Number</th>
                        <th scope="col" class="col-customer">Customer Name</th>
                        <th scope="col">Date</th>
                        <th scope="col" class="text-right">Subtotal</th>
                        <th scope="col" class="text-right">Discount</th>
                        <th scope="col" class="text-right col-grand-total">Grand Total</th>
                        <th scope="col" class="text-right">Paid Amount</th>
                        <th scope="col" class="text-right">Due Amount</th>
                        <th scope="col" class="col-payment-status">Payment Status</th>
                        <th scope="col">Sale Status</th>
                        <th scope="col">Created By</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sales as $sale)
                        <tr class="{{ $sale->isCancelled() ? 'is-cancelled' : '' }}">
                            <td class="col-invoice"><a href="{{ route('sales.show', $sale) }}" class="record-code">{{ $sale->invoice_number }}</a></td>
                            <td class="col-customer">
                                <span class="record-name">{{ $sale->party?->party_name ?? '�' }}</span>
                                @if ($sale->party?->party_code)
                                    <span class="record-subtitle">{{ $sale->party->party_code }}</span>
                                @endif
                            </td>
                            <td class="numeric">
                                {{ $sale->sale_date?->format('d M Y') }}
                                @if ($dueState = \App\Services\PaymentReminderService::describeDueState($sale))
                                    <span class="record-subtitle">Due {{ $sale->due_date->format('d M') }} &middot; {{ $dueState['badge'] }}</span>
                                @endif
                            </td>
                            <td class="text-right numeric">{{ number_format((float) $sale->subtotal, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $sale->discount_amount, 2) }}</td>
                            <td class="text-right numeric col-grand-total">{{ number_format((float) $sale->grand_total, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $sale->paid_amount, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $sale->due_amount, 2) }}</td>
                            <td class="col-payment-status"><span class="pay-badge pay-badge--{{ $sale->payment_status }}">{{ ucfirst($sale->payment_status) }}</span></td>
                            <td>
                                <span class="status-badge status-badge--{{ $sale->status === 'confirmed' ? 'active' : 'inactive' }}">
                                    <span class="status-badge-dot" aria-hidden="true"></span>
                                    {{ ucfirst($sale->status) }}
                                </span>
                            </td>
                            <td><span class="record-name">{{ $sale->user?->name ?? "—" }}</span></td>
                            <td class="col-actions">
                                <div class="sale-action-dropdown">
                                    <button type="button" class="btn btn-sm btn-outline sale-action-toggle js-action-toggle" aria-expanded="false">
                                        Actions <span class="sale-action-caret">▾</span>
                                    </button>
                                    <div class="sale-action-menu">
                                        <a href="{{ route('sales.show', $sale) }}" class="sale-action-item">View</a>
                                        @if (! $sale->isCancelled())
                                            <a href="{{ route('sales.edit', $sale) }}" class="sale-action-item">Edit</a>
                                            <form id="cancel-sale-{{ $sale->id }}" method="POST" action="{{ route('sales.cancel', $sale) }}" class="sale-action-form">
                                                @csrf
                                                <button type="button" class="sale-action-item sale-action-item--danger js-cancel-sale"
                                                        data-form="cancel-sale-{{ $sale->id }}"
                                                        data-invoice="{{ $sale->invoice_number }}">Cancel</button>
                                            </form>
                                        @endif
                                        <a href="{{ route('sales.print', $sale) }}" class="sale-action-item" target="_blank" rel="noopener">Print</a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="12" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No sale invoices found"
                                    :description="$hasFilters ? 'Try different filters or reset them.' : 'Record your first customer sale to dispatch stock from inventory.'"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="sale-mobile-list" aria-label="Sale list">
            @forelse ($sales as $sale)
                <article class="sale-mobile-card {{ $sale->isCancelled() ? 'is-cancelled' : '' }}">
                    <div class="sale-mobile-card__head">
                        <div class="sale-mobile-card__identity">
                            <a href="{{ route('sales.show', $sale) }}" class="record-code">{{ $sale->invoice_number }}</a>
                            <span class="record-name">{{ $sale->party?->party_name ?? '�' }}</span>
                            @if ($sale->party?->party_code)
                                <span class="record-subtitle">{{ $sale->party->party_code }}</span>
                            @endif
                        </div>
                        <div class="sale-mobile-card__badges">
                            <span class="pay-badge pay-badge--{{ $sale->payment_status }}">{{ ucfirst($sale->payment_status) }}</span>
                            <span class="status-badge status-badge--{{ $sale->status === 'confirmed' ? 'active' : 'inactive' }}">
                                <span class="status-badge-dot" aria-hidden="true"></span>
                                {{ ucfirst($sale->status) }}
                            </span>
                        </div>
                    </div>
                    <dl class="sale-mobile-card__grid">
                        <div><dt>Date</dt><dd class="numeric">{{ $sale->sale_date?->format('d M Y') }}</dd></div>
                        <div><dt>Subtotal</dt><dd class="numeric">{{ number_format((float) $sale->subtotal, 2) }}</dd></div>
                        <div><dt>Discount</dt><dd class="numeric">{{ number_format((float) $sale->discount_amount, 2) }}</dd></div>
                        <div><dt>Grand Total</dt><dd class="numeric">{{ number_format((float) $sale->grand_total, 2) }}</dd></div>
                        <div><dt>Paid Amount</dt><dd class="numeric">{{ number_format((float) $sale->paid_amount, 2) }}</dd></div>
                        <div><dt>Due Amount</dt><dd class="numeric">{{ number_format((float) $sale->due_amount, 2) }}</dd></div>
                    </dl>
                    <div class="sale-mobile-card__actions row-actions">
                        <a href="{{ route('sales.show', $sale) }}" class="btn btn-sm btn-outline">View</a>
                        @if (! $sale->isCancelled())
                            <a href="{{ route('sales.edit', $sale) }}" class="btn btn-sm btn-outline">Edit</a>
                            <form id="cancel-sale-mobile-{{ $sale->id }}" method="POST" action="{{ route('sales.cancel', $sale) }}">
                                @csrf
                                <button type="button" class="btn btn-sm btn-danger js-cancel-sale"
                                        data-form="cancel-sale-mobile-{{ $sale->id }}"
                                        data-invoice="{{ $sale->invoice_number }}">Cancel</button>
                            </form>
                        @endif
                        <a href="{{ route('sales.print', $sale) }}" class="btn btn-sm btn-outline" target="_blank" rel="noopener">Print</a>
                    </div>
                </article>
            @empty
                <div class="sale-mobile-empty">
                    <x-admin.empty-state
                        title="No sale invoices found"
                        :description="$hasFilters ? 'Try different filters or reset them.' : 'Record your first customer sale to dispatch stock from inventory.'"
                    />
                </div>
            @endforelse
        </div>

        <div class="sale-table-footer">
            {{ $sales->links('sales.partials.pagination') }}
        </div>
    </section>

    @include('sales.partials.cancel-modal')
@endsection

@push('scripts')
    <style>
        .sale-action-dropdown { position: relative; display: inline-block; }
        .sale-action-toggle { display: inline-flex; align-items: center; gap: 6px; font-weight: 500; border-radius: 8px; }
        .sale-action-caret { font-size: 10px; line-height: 1; }
        .sale-action-menu {
            display: none; position: absolute; right: 0; top: calc(100% + 4px); z-index: 50;
            min-width: 140px; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.12); padding: 6px; text-align: left;
        }
        .sale-action-dropdown.is-open .sale-action-menu { display: block; }
        .sale-action-form { margin: 0; }
        .sale-action-item {
            display: block; width: 100%; padding: 8px 12px; border: 0; background: transparent;
            color: #0f172a; font-size: 14px; font-weight: 500; text-decoration: none; border-radius: 6px;
            cursor: pointer; text-align: left;
        }
        .sale-action-item:hover { background: #f1f5f9; }
        .sale-action-item--danger { color: #b91c1c; }
        .sale-action-item--danger:hover { background: #fef2f2; }
    </style>
    <script src="{{ asset('assets/js/sales.js') }}" defer></script>
    <script>
        document.addEventListener('click', function (e) {
            var toggle = e.target.closest('.js-action-toggle');
            if (toggle) {
                var dropdown = toggle.closest('.sale-action-dropdown');
                var wasOpen = dropdown.classList.contains('is-open');
                document.querySelectorAll('.sale-action-dropdown.is-open').forEach(function (el) {
                    el.classList.remove('is-open');
                });
                if (!wasOpen) dropdown.classList.add('is-open');
                return;
            }
            if (!e.target.closest('.sale-action-menu')) {
                document.querySelectorAll('.sale-action-dropdown.is-open').forEach(function (el) {
                    el.classList.remove('is-open');
                });
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.sale-action-dropdown.is-open').forEach(function (el) {
                    el.classList.remove('is-open');
                });
                return;
            }
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            var tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
            if (tag === 'input' || tag === 'textarea' || tag === 'select' || (e.target && e.target.isContentEditable)) return;
            var wrap = document.getElementById('saleTableWrap');
            if (!wrap) return;
            wrap.scrollBy({ left: e.key === 'ArrowRight' ? 120 : -120, behavior: 'smooth' });
            e.preventDefault();
        });
    </script>
@endpush
