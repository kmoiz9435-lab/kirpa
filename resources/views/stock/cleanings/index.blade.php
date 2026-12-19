@extends('layouts.admin')

@section('title', 'Stock Cleaning — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Cleaning & Curancet / Byproduct separation')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Stock Cleaning" subtitle="Convert raw purchased stock into separate Cleaned stock and Curancet / Byproduct stock.">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('stock.cleanings.create') }}" class="btn btn-primary">New Cleaning Batch</a>
                <a href="{{ route('stock.current') }}" class="btn btn-outline">Current Stock</a>
                <a href="{{ route('stock.dashboard') }}" class="btn btn-outline">Stock Dashboard</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <section class="stock-kpi-grid" aria-label="Cleaning summary">
        <x-admin.kpi-card label="Cleaning Batches" :value="(string) $totals['batches']" note="Total batches processed" tone="blue" />
        <x-admin.kpi-card label="Raw Stock Used" :value="number_format($totals['raw_used'], 3)" note="Total input cleaned" tone="indigo" />
        <x-admin.kpi-card label="Cleaned Output" :value="number_format($totals['cleaned_out'], 3)" note="Ready for sale" tone="emerald" />
        <x-admin.kpi-card label="Curancet / Byproduct" :value="number_format($totals['byproduct_out'], 3)" note="Separate byproduct stock" tone="amber" />
        <x-admin.kpi-card label="Wastage / Loss" :value="number_format($totals['wastage'], 3)" note="Cleaning dust / loss" tone="rose" />
    </section>

    <section class="card stock-card" aria-label="Cleaning batches history">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Cleaning History</h2>
                <p class="card-subtitle">{{ $batches->total() }} batch(es)</p>
            </div>
        </div>

        <form method="GET" action="{{ route('stock.cleanings.index') }}" class="stock-filters" role="search">
            <div class="filter-field filter-field--search">
                <label for="cleaningSearch" class="sr-only">Search batches</label>
                <input type="search" id="cleaningSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Batch number or product name" autocomplete="off">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($search !== '')
                    <a href="{{ route('stock.cleanings.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Batch #</th>
                        <th scope="col">Date</th>
                        <th scope="col">Raw Product</th>
                        <th scope="col" class="text-right">Input</th>
                        <th scope="col">Cleaned Product</th>
                        <th scope="col" class="text-right">Cleaned</th>
                        <th scope="col">Curancet / Byproduct</th>
                        <th scope="col" class="text-right">Curancet</th>
                        <th scope="col">Dal / Packing</th>
                        <th scope="col" class="text-right">Wastage</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-actions">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($batches as $batch)
                        <tr>
                            <td><a href="{{ route('stock.cleanings.show', $batch) }}" class="record-code">{{ $batch->batch_number }}</a></td>
                            <td class="numeric">{{ $batch->cleaning_date->format('d M Y') }}</td>
                            <td>{{ $batch->sourceProduct?->product_name ?? '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $batch->input_quantity, 3) }}</td>
                            <td>{{ $batch->cleanedProduct?->product_name ?? '—' }}</td>
                            <td class="text-right numeric"><strong>{{ number_format((float) $batch->cleaned_quantity, 3) }}</strong></td>
                            <td>{{ $batch->byproductProduct?->product_name ?? '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $batch->byproduct_quantity, 3) }}</td>
                            <td>
                                @if ($batch->has_milling)
                                    <span>Dal: {{ number_format((float) $batch->dal_quantity, 3) }}</span>
                                @endif
                                @if ($batch->packing_mode !== 'loose')
                                    <span class="record-subtitle">{{ $batch->bag_count }}x {{ number_format((float) $batch->bag_weight, 0) }} KG Bag</span>
                                @else
                                    <span class="record-subtitle">Loose</span>
                                @endif
                            </td>
                            <td class="text-right numeric">{{ number_format((float) $batch->wastage_quantity, 3) }}</td>
                            <td>
                                <span class="status-badge status-badge--{{ $batch->isCompleted() ? 'active' : 'pending' }}">
                                    {{ ucfirst($batch->status ?? 'completed') }}
                                </span>
                            </td>
                            <td class="col-actions">
                                <div class="row-actions">
                                    <a href="{{ route('stock.cleanings.show', $batch) }}" class="btn btn-outline btn-sm">View</a>
                                    @if ($batch->isPending() || auth()->user()?->isSuperAdmin())
                                        <a href="{{ route('stock.cleanings.edit', $batch) }}" class="btn btn-primary btn-sm">Edit</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="12" class="table-empty-cell">No cleaning batches recorded yet. Click "New Cleaning Batch" to start.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('stock.partials.pagination', ['paginator' => $batches])
    </section>
@endsection
