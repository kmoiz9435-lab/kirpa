@extends('layouts.admin')

@section('title', 'Cleaning Batch '.$cleaning->batch_number.' — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Cleaning batch '.$cleaning->batch_number)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header :title="'Batch '.$cleaning->batch_number" :subtitle="'Cleaned on '.$cleaning->cleaning_date->format('d M Y').' · Status: '.ucfirst($cleaning->status ?? 'completed')">
        <x-slot:actions>
            <div class="quick-actions">
                @if ($cleaning->isPending() || auth()->user()?->isSuperAdmin())
                    <a href="{{ route('stock.cleanings.edit', $cleaning) }}" class="btn btn-primary">{{ $cleaning->isPending() ? 'Edit / Complete Batch' : 'Edit Batch (Super Admin)' }}</a>
                @endif
                <a href="{{ route('stock.cleanings.create') }}" class="btn btn-outline">New Cleaning Batch</a>
                <a href="{{ route('stock.cleanings.index') }}" class="btn btn-outline">&larr; All Batches</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <section class="stock-kpi-grid" aria-label="Batch breakdown">
        <x-admin.kpi-card label="Raw Used" :value="number_format((float) $cleaning->input_quantity, 3)" :note="$cleaning->sourceProduct?->product_name ?? '—'" tone="indigo" />
        <x-admin.kpi-card label="Cleaned Output" :value="number_format((float) $cleaning->cleaned_quantity, 3)" :note="$cleaning->cleanedProduct?->product_name ?? '—'" tone="emerald" />
        <x-admin.kpi-card label="Curancet / Byproduct" :value="number_format((float) $cleaning->byproduct_quantity, 3)" :note="$cleaning->byproductProduct?->product_name ?? 'None'" tone="amber" />
        <x-admin.kpi-card label="Cleaning Wastage" :value="number_format((float) $cleaning->wastage_quantity, 3)" :note="'Cleaned yield: '.$cleaning->yieldPercentage().'%'" tone="rose" />
        @if ($cleaning->has_milling)
            <x-admin.kpi-card label="Dal Output" :value="number_format((float) $cleaning->dal_quantity, 3)" :note="($cleaning->dalProduct?->product_name ?? '—').' (Milled: '.number_format((float) $cleaning->milled_input_quantity, 3).')'" tone="blue" />
            <x-admin.kpi-card label="Dal Byproduct" :value="number_format((float) $cleaning->dal_byproduct_quantity, 3)" :note="$cleaning->dalByproductProduct?->product_name ?? 'None'" tone="slate" />
        @endif
        <x-admin.kpi-card label="Packing" :value="$cleaning->packing_mode === 'loose' ? 'All Loose' : $cleaning->bag_count.' Bags'" :note="$cleaning->packing_mode === 'loose' ? number_format((float) $cleaning->loose_quantity, 3).' loose' : number_format((float) $cleaning->bag_weight, 3).' KG/bag · Loose: '.number_format((float) $cleaning->loose_quantity, 3)" tone="sky" />
    </section>

    @if ($cleaning->outputs->isNotEmpty())
        <section class="card stock-card" aria-label="Child output products" style="margin-bottom: 16px;">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Child Output Products</h2>
                    <p class="card-subtitle">Multiple child products produced from {{ $cleaning->sourceProduct?->product_name ?? 'parent product' }}.</p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="data-table stock-table">
                    <thead>
                        <tr>
                            <th scope="col">#</th>
                            <th scope="col">Child Product</th>
                            <th scope="col">Output Type</th>
                            <th scope="col" class="text-right">Quantity</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cleaning->outputs as $idx => $out)
                            <tr>
                                <td>{{ $idx + 1 }}</td>
                                <td>
                                    <a href="{{ route('stock.products.show', $out->product_id) }}" class="record-name">
                                        {{ $out->product?->product_name ?? '—' }}
                                    </a>
                                    <span class="text-muted" style="font-size: 12px;">{{ $out->product?->item_code }}</span>
                                </td>
                                <td>
                                    <span class="type-badge type-badge--{{ $out->output_type === 'byproduct' ? 'out' : 'in' }}">
                                        {{ ucfirst($out->output_type) }}
                                    </span>
                                </td>
                                <td class="text-right numeric">{{ number_format((float) $out->quantity, 3) }} {{ $out->product?->unit?->short_name ?? '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <section class="card stock-card" aria-label="Batch stock movements">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Stock Movements Generated</h2>
                <p class="card-subtitle">{{ $cleaning->notes ?: 'Automatic stock ledger entries for this cleaning batch.' }}</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">Movement</th>
                        <th scope="col" class="text-right">Quantity</th>
                        <th scope="col" class="text-right">Balance After</th>
                        <th scope="col">Note</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($movements as $m)
                        <tr>
                            <td>
                                <a href="{{ route('stock.products.show', $m->product_id) }}" class="record-name">
                                    {{ $m->product?->product_name ?? '—' }}
                                </a>
                            </td>
                            <td>
                                <span class="type-badge type-badge--{{ (float) $m->quantity > 0 ? 'in' : 'out' }}">
                                    {{ (float) $m->quantity > 0 ? 'Stock In' : 'Stock Out' }}
                                </span>
                            </td>
                            <td class="text-right numeric">{{ number_format((float) $m->quantity, 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $m->balance_after, 3) }}</td>
                            <td>{{ $m->note }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
