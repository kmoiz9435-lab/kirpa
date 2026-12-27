@extends('layouts.admin')

@section('title', 'Transfer '.$transfer->transfer_number.' — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Transfer '.$transfer->transfer_number)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header :title="'Transfer '.$transfer->transfer_number" :subtitle="$transfer->fromWarehouse?->name.' → '.$transfer->toWarehouse?->name.' · '.$transfer->transfer_date->format('d M Y')">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('stock.transfers.create') }}" class="btn btn-primary">+ New Transfer</a>
                <a href="{{ route('stock.transfers.index') }}" class="btn btn-outline">&larr; All Transfers</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <section class="card stock-card">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Transferred Items</h2>
                <p class="card-subtitle">{{ $transfer->notes ?: 'Warehouse stock transfer completed.' }}</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">SKU</th>
                        <th scope="col">From Warehouse</th>
                        <th scope="col">To Warehouse</th>
                        <th scope="col">Unit</th>
                        <th scope="col" class="text-right">Quantity Transferred</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($transfer->items as $item)
                        <tr>
                            <td><a href="{{ route('stock.products.show', $item->product_id) }}" class="record-name">{{ $item->product?->product_name ?? '—' }}</a></td>
                            <td><code class="record-code">{{ $item->product?->sku ?? '—' }}</code></td>
                            <td><span class="badge badge-subtle">{{ $transfer->fromWarehouse?->name ?? '—' }}</span></td>
                            <td><span class="badge badge-subtle">{{ $transfer->toWarehouse?->name ?? '—' }}</span></td>
                            <td>{{ $item->product?->unit?->short_name ?? '—' }}</td>
                            <td class="text-right numeric"><strong>{{ number_format((float) $item->quantity, 3) }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
