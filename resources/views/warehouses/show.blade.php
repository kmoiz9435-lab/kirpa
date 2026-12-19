@extends('layouts.admin')

@section('title', $warehouse->name.' Stock — ProWave Technologies')
@section('page_title', 'Warehouses')
@section('page_subtitle', $warehouse->name.' ('.$warehouse->code.')')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header :title="$warehouse->name" :subtitle="($warehouse->location ?: 'Warehouse inventory').' · Code: '.$warehouse->code">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('stock.transfers.create') }}" class="btn btn-primary">Transfer Stock</a>
                <a href="{{ route('stock.opening.index') }}" class="btn btn-outline">+ Opening Stock</a>
                <a href="{{ route('warehouses.index') }}" class="btn btn-outline">&larr; All Warehouses</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card stock-card" aria-label="Warehouse stock">
        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">SKU</th>
                        <th scope="col">Category</th>
                        <th scope="col">Unit</th>
                        <th scope="col" class="text-right">Quantity in Warehouse</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($stocks as $ws)
                        <tr>
                            <td><a href="{{ route('stock.products.show', $ws->product_id) }}" class="record-name">{{ $ws->product?->product_name ?? '—' }}</a></td>
                            <td><code class="record-code">{{ $ws->product?->sku ?? '—' }}</code></td>
                            <td>{{ $ws->product?->category?->category_name ?? '—' }}</td>
                            <td>{{ $ws->product?->unit?->short_name ?? '—' }}</td>
                            <td class="text-right numeric"><strong>{{ number_format((float) $ws->quantity, 3) }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="table-empty-cell">No stock in this warehouse yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('stock.partials.pagination', ['paginator' => $stocks])
    </section>
@endsection
