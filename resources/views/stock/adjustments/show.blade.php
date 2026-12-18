@extends('layouts.admin')

@section('title', 'Adjustment Details — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Adjustment details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Stock Adjustment" subtitle="Recorded {{ $adjustment->adjustment_date?->format('d M Y') }}">
        <x-slot:actions>
            <a href="{{ route('stock.products.show', $adjustment->product) }}" class="btn btn-outline">Product stock</a>
            <a href="{{ route('stock.adjustments.index') }}" class="btn btn-outline">&larr; Adjustment history</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <section class="card" aria-label="Adjustment details">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Adjustment Record</h2>
                <p class="card-subtitle">Audit record — it cannot be edited after saving.</p>
            </div>
            <div class="card-actions">
                <span class="type-badge type-badge--{{ $adjustment->adjustment_type === 'increase' ? 'in' : 'out' }}">{{ ucfirst($adjustment->adjustment_type) }}</span>
            </div>
        </div>
        <div class="card-body">
            <dl class="detail-grid">
                <div><dt>Product</dt><dd>{{ $adjustment->product?->product_name ?? '—' }}</dd></div>
                <div><dt>SKU</dt><dd><code class="record-code">{{ $adjustment->product?->sku ?? '—' }}</code></dd></div>
                <div><dt>Adjustment quantity</dt><dd>{{ number_format((float) $adjustment->quantity, 3) }}</dd></div>
                <div><dt>Previous quantity</dt><dd>{{ number_format((float) $adjustment->previous_quantity, 3) }}</dd></div>
                <div><dt>New quantity</dt><dd>{{ number_format((float) $adjustment->new_quantity, 3) }}</dd></div>
                <div><dt>Reason</dt><dd>{{ $adjustment->reason }}</dd></div>
                <div><dt>Date</dt><dd>{{ $adjustment->adjustment_date?->format('d M Y') }}</dd></div>
                <div><dt>Recorded by</dt><dd>{{ $adjustment->user?->name ?? 'System' }}</dd></div>
                <div><dt>Remarks</dt><dd>{{ $adjustment->remarks ?: '—' }}</dd></div>
                <div><dt>Recorded at</dt><dd>{{ $adjustment->created_at?->format('d M Y, H:i') }}</dd></div>
            </dl>
        </div>
    </section>
@endsection
