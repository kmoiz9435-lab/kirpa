@extends('layouts.admin')

@section('title', 'Sale Orders — ProWave Technologies')
@section('page_title', 'Sale Orders')
@section('page_subtitle', 'Manage customer sale orders and convert to Sales')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Sale Orders" subtitle="Create customer sale orders and convert them to Sales invoices in one click.">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('sale-orders.create') }}" class="btn btn-primary">+ New Sale Order</a>
                <a href="{{ route('sales.index') }}" class="btn btn-outline">Sales</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('sales.partials.flash')

    <section class="card">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Sale Orders</h2>
                <p class="card-subtitle">{{ $orders->total() }} order(s)</p>
            </div>
        </div>

        <form method="GET" action="{{ route('sale-orders.index') }}" class="sale-filters" role="search">
            <div class="filter-field filter-field--search">
                <input type="search" name="search" class="filter-input filter-input--search" value="{{ $search }}" placeholder="Order # or customer name" autocomplete="off">
            </div>
            <div class="filter-field">
                <select name="status" class="filter-input js-auto-submit">
                    <option value="">All statuses</option>
                    <option value="pending" @selected($status === 'pending')>Pending</option>
                    <option value="partial" @selected($status === 'partial')>Partial</option>
                    <option value="converted" @selected($status === 'converted')>Converted</option>
                    <option value="cancelled" @selected($status === 'cancelled')>Cancelled</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                @if ($search !== '' || $status)
                    <a href="{{ route('sale-orders.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive sale-table-wrap" tabindex="0" id="saleOrderTableWrap">
            <table class="data-table sale-orders-table">
                <thead>
                    <tr>
                        <th scope="col">Order #</th>
                        <th scope="col">Order Date</th>
                        <th scope="col">Customer</th>
                        <th scope="col" class="text-right">Items</th>
                        <th scope="col" class="text-right">Grand Total</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-actions">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr>
                            <td><a href="{{ route('sale-orders.show', $order) }}" class="record-code">{{ $order->order_number }}</a></td>
                            <td class="numeric">{{ $order->order_date->format('d M Y') }}</td>
                            <td>{{ $order->party?->party_name ?? '—' }}</td>
                            <td class="text-right numeric">{{ (int) ($order->items_count ?? 0) }}</td>
                            <td class="text-right numeric"><strong>{{ number_format((float) $order->grand_total, 2) }}</strong></td>
                            <td>
                                <span class="status-badge status-badge--{{ $order->status === 'converted' ? 'active' : ($order->status === 'cancelled' ? 'inactive' : 'pending') }}">
                                    {{ ucfirst($order->status) }}
                                </span>
                            </td>
                            <td class="col-actions">
                                <a href="{{ route('sale-orders.show', $order) }}" class="btn btn-outline btn-sm">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="table-empty-cell">No sale orders created yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="sale-table-footer">
            {{ $orders->links('sales.partials.pagination') }}
        </div>
    </section>

    <style>
        .sale-orders-table {
            width: 100%;
            border-collapse: collapse;
        }
        .sale-orders-table th,
        .sale-orders-table td {
            white-space: nowrap;
            vertical-align: middle;
            padding: 12px 18px;
        }
        .sale-orders-table th.text-right,
        .sale-orders-table td.text-right {
            text-align: right;
        }
        .sale-orders-table th.col-actions,
        .sale-orders-table td.col-actions {
            text-align: right;
            width: 1%;
        }
        .sale-orders-table tbody tr:hover {
            background-color: #f8fafc;
        }
    </style>
    <script>
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            var tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
            if (tag === 'input' || tag === 'textarea' || tag === 'select' || (e.target && e.target.isContentEditable)) return;
            var wrap = document.getElementById('saleOrderTableWrap');
            if (!wrap) return;
            wrap.scrollBy({ left: e.key === 'ArrowRight' ? 120 : -120, behavior: 'smooth' });
            e.preventDefault();
        });
    </script>
@endsection
