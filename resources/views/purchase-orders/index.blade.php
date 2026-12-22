@extends('layouts.admin')

@section('title', 'Purchase Orders — ProWave Technologies')
@section('page_title', 'Purchase Orders')
@section('page_subtitle', 'Manage supplier purchase orders and convert to Purchases')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Purchase Orders" subtitle="Create purchase orders before receiving stock and convert them in one click.">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('purchase-orders.create') }}" class="btn btn-primary">+ New Purchase Order</a>
                <a href="{{ route('purchases.index') }}" class="btn btn-outline">Purchases</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('purchases.partials.flash')

    <section class="card">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Purchase Orders</h2>
                <p class="card-subtitle">{{ $orders->total() }} order(s)</p>
            </div>
        </div>

        <form method="GET" action="{{ route('purchase-orders.index') }}" class="purchase-filters" role="search">
            <div class="filter-field filter-field--search">
                <input type="search" name="search" class="filter-input filter-input--search" value="{{ $search }}" placeholder="Order # or supplier name" autocomplete="off">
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
                    <a href="{{ route('purchase-orders.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Order #</th>
                        <th scope="col">Order Date</th>
                        <th scope="col">Supplier</th>
                        <th scope="col" class="text-right">Items</th>
                        <th scope="col" class="text-right">Grand Total</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-actions">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr>
                            <td><a href="{{ route('purchase-orders.show', $order) }}" class="record-code">{{ $order->order_number }}</a></td>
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
                                <a href="{{ route('purchase-orders.show', $order) }}" class="btn btn-outline btn-sm">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="table-empty-cell">No purchase orders created yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('purchases.partials.pagination', ['paginator' => $orders])
    </section>
@endsection
