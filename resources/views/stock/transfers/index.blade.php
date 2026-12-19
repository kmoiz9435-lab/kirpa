@extends('layouts.admin')

@section('title', 'Warehouse Stock Transfers — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Warehouse-to-warehouse stock transfers')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Stock Transfers" subtitle="Move stock safely between warehouses with full history.">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('stock.transfers.create') }}" class="btn btn-primary">+ New Transfer</a>
                <a href="{{ route('warehouses.index') }}" class="btn btn-outline">Warehouses</a>
                <a href="{{ route('stock.dashboard') }}" class="btn btn-outline">Stock Dashboard</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <section class="card stock-card" aria-label="Stock transfers">
        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Transfer #</th>
                        <th scope="col">Date</th>
                        <th scope="col">From Warehouse</th>
                        <th scope="col">To Warehouse</th>
                        <th scope="col" class="text-right">Items</th>
                        <th scope="col" class="text-right">Total Qty</th>
                        <th scope="col" class="col-actions">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($transfers as $t)
                        <tr>
                            <td><a href="{{ route('stock.transfers.show', $t) }}" class="record-code">{{ $t->transfer_number }}</a></td>
                            <td class="numeric">{{ $t->transfer_date->format('d M Y') }}</td>
                            <td>{{ $t->fromWarehouse?->name ?? '—' }}</td>
                            <td>{{ $t->toWarehouse?->name ?? '—' }}</td>
                            <td class="text-right numeric">{{ (int) ($t->items_count ?? 0) }}</td>
                            <td class="text-right numeric"><strong>{{ number_format((float) ($t->total_quantity ?? 0), 3) }}</strong></td>
                            <td class="col-actions">
                                <a href="{{ route('stock.transfers.show', $t) }}" class="btn btn-outline btn-sm">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="table-empty-cell">No stock transfers recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('stock.partials.pagination', ['paginator' => $transfers])
    </section>
@endsection
