@extends('layouts.admin')

@section('title', 'Stock Movements — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Movement history')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Stock Movement History" subtitle="Complete, auditable trail of every quantity change.">
        <x-slot:actions>
            <a href="{{ route('stock.dashboard') }}" class="btn btn-outline">Dashboard</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <section class="card stock-card" aria-label="Stock movement history">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Movement Ledger</h2>
                <p class="card-subtitle">Opening stock, purchases, sales, cancellations and adjustments.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('stock.movements') }}" class="stock-filters" id="stockFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="movementProduct" class="sr-only">Product</label>
                <select id="movementProduct" name="product_id" class="filter-input js-auto-submit">
                    <option value="">All products</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected($productId === $product->id)>{{ $product->product_name }} ({{ $product->sku }})</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="movementType" class="sr-only">Transaction type</label>
                <select id="movementType" name="type" class="filter-input js-auto-submit">
                    <option value="">All transactions</option>
                    @foreach ($types as $key => $label)
                        <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="movementDirection" class="sr-only">Direction</label>
                <select id="movementDirection" name="direction" class="filter-input js-auto-submit">
                    <option value="">In and out</option>
                    <option value="in" @selected($direction === 'in')>Stock in</option>
                    <option value="out" @selected($direction === 'out')>Stock out</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="movementFrom" class="sr-only">From date</label>
                <input type="date" id="movementFrom" name="from" class="filter-input" value="{{ $from }}">
            </div>
            <div class="filter-field">
                <label for="movementTo" class="sr-only">To date</label>
                <input type="date" id="movementTo" name="to" class="filter-input" value="{{ $to }}">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('stock.movements') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table stock-table stock-table--movements">
                <thead>
                    <tr>
                        <th scope="col">Date &amp; Time</th>
                        <th scope="col">Product</th>
                        <th scope="col">Transaction Type</th>
                        <th scope="col">Reference Number</th>
                        <th scope="col" class="text-right">Stock In</th>
                        <th scope="col" class="text-right">Stock Out</th>
                        <th scope="col" class="text-right">Balance After</th>
                        <th scope="col">Description</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($movements as $row)
                        @php $movement = $row['movement']; @endphp
                        <tr>
                            <td class="numeric">{{ $movement->occurred_at?->format('d M Y, H:i') ?? $movement->created_at?->format('d M Y, H:i') }}</td>
                            <td>
                                <a href="{{ route('stock.products.show', $movement->product) }}" class="record-name">{{ $movement->product?->product_name ?? '—' }}</a>
                                <span class="record-subtitle">{{ $movement->product?->sku }}</span>
                            </td>
                            <td><span class="type-badge type-badge--{{ $row['direction'] }}">{{ $row['label'] }}</span></td>
                            <td>
                                @if ($movement->reference_type)
                                    <code class="record-code">{{ $movement->reference_type }} #{{ $movement->reference_id }}</code>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="text-right numeric in-cell">{{ $row['direction'] === 'in' ? number_format((float) $movement->quantity, 3) : '—' }}</td>
                            <td class="text-right numeric out-cell">{{ $row['direction'] === 'out' ? number_format(abs((float) $movement->quantity), 3) : '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $movement->balance_after, 3) }}</td>
                            <td>{{ $movement->note ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No stock movements found"
                                    :description="$hasFilters ? 'Try different filters or reset them.' : 'Movements are created by purchases, sales and adjustments.'"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="stock-table-footer">
            {{ $movements->links('stock.partials.pagination') }}
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/stock.js') }}" defer></script>
@endpush
