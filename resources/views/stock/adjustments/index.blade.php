@extends('layouts.admin')

@section('title', 'Stock Adjustments — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Adjustment history')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Stock Adjustments" subtitle="Controlled quantity changes with a full audit trail.">
        <x-slot:actions>
            <a href="{{ route('stock.adjustments.create') }}" class="btn btn-primary">New Adjustment</a>
            <a href="{{ route('stock.dashboard') }}" class="btn btn-outline">Dashboard</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <section class="card stock-card" aria-label="Adjustment history">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Adjustment History</h2>
                <p class="card-subtitle">{{ $adjustments->total() }} adjustment(s)</p>
            </div>
        </div>

        <form method="GET" action="{{ route('stock.adjustments.index') }}" class="stock-filters" id="stockFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="adjustmentSearch" class="sr-only">Search adjustments</label>
                <input type="search" id="adjustmentSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Search product name or SKU" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="adjustmentType" class="sr-only">Adjustment type</label>
                <select id="adjustmentType" name="adjustment_type" class="filter-input js-auto-submit">
                    <option value="">All adjustments</option>
                    <option value="increase" @selected($type === 'increase')>Increase</option>
                    <option value="decrease" @selected($type === 'decrease')>Decrease</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('stock.adjustments.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Product</th>
                        <th scope="col">Type</th>
                        <th scope="col" class="text-right">Quantity</th>
                        <th scope="col" class="text-right">Previous</th>
                        <th scope="col" class="text-right">New</th>
                        <th scope="col">Reason</th>
                        <th scope="col">Recorded By</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($adjustments as $adjustment)
                        <tr>
                            <td class="numeric">{{ $adjustment->adjustment_date?->format('d M Y') }}</td>
                            <td><span class="record-name">{{ $adjustment->product?->product_name ?? '—' }}</span></td>
                            <td><span class="type-badge type-badge--{{ $adjustment->adjustment_type === 'increase' ? 'in' : 'out' }}">{{ ucfirst($adjustment->adjustment_type) }}</span></td>
                            <td class="text-right numeric">{{ number_format((float) $adjustment->quantity, 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $adjustment->previous_quantity, 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $adjustment->new_quantity, 3) }}</td>
                            <td>{{ $adjustment->reason }}</td>
                            <td>{{ $adjustment->user?->name ?? 'System' }}</td>
                            <td><a href="{{ route('stock.adjustments.show', $adjustment) }}" class="btn btn-sm btn-outline">View</a></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No adjustments recorded"
                                    :description="$hasFilters ? 'Try different filters or reset them.' : 'Stock adjustments will appear here with their full audit trail.'"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="stock-table-footer">
            {{ $adjustments->links('stock.partials.pagination') }}
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/stock.js') }}" defer></script>
@endpush
