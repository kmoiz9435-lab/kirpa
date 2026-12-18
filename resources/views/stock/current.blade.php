@extends('layouts.admin')

@section('title', 'Current Stock — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Current stock')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Current Stock" subtitle="On-hand quantity, valuation and stock status by product.">
        <x-slot:actions>
            <a href="{{ route('stock.adjustments.create') }}" class="btn btn-primary">Adjust Stock</a>
            <a href="{{ route('stock.dashboard') }}" class="btn btn-outline">Dashboard</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <section class="card stock-card" aria-label="Current stock list">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Inventory by Product</h2>
                <p class="card-subtitle">{{ $products->total() }} product(s) in view</p>
            </div>
        </div>

        <form method="GET" action="{{ route('stock.current') }}" class="stock-filters" id="stockFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="stockSearch" class="sr-only">Search stock</label>
                <input type="search" id="stockSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Search product name or SKU" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="stockCategory" class="sr-only">Category</label>
                <select id="stockCategory" name="category_id" class="filter-input js-auto-submit">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->category_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="stockStatus" class="sr-only">Stock status</label>
                <select id="stockStatus" name="status" class="filter-input js-auto-submit">
                    <option value="">All stock statuses</option>
                    <option value="in" @selected($status === 'in')>In stock</option>
                    <option value="low" @selected($status === 'low')>Low stock</option>
                    <option value="out" @selected($status === 'out')>Out of stock</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('stock.current') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Product Name</th>
                        <th scope="col">SKU</th>
                        <th scope="col">Category</th>
                        <th scope="col">Unit</th>
                        <th scope="col" class="text-right">Available Quantity</th>
                        <th scope="col" class="text-right">Purchase Price</th>
                        <th scope="col" class="text-right">Stock Value</th>
                        <th scope="col" class="text-right">Minimum Stock</th>
                        <th scope="col">Stock Status</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $row)
                        <tr>
                            <td><span class="record-name">{{ $row['product']->product_name }}</span></td>
                            <td><code class="record-code">{{ $row['product']->sku }}</code></td>
                            <td>{{ $row['product']->category?->category_name ?? '—' }}</td>
                            <td>{{ $row['product']->unit?->short_name ?? '—' }}</td>
                            <td class="text-right numeric">{{ number_format($row['quantity'], 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $row['product']->purchase_price, 2) }}</td>
                            <td class="text-right numeric">{{ number_format($row['value'], 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $row['product']->minimum_stock, 3) }}</td>
                            <td>
                                <span class="stock-badge stock-badge--{{ $row['status'] }}">{{ ucfirst($row['status']) }}</span>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('stock.products.show', $row['product']) }}" class="btn btn-sm btn-outline">Details</a>
                                    <a href="{{ route('stock.adjustments.create', ['product_id' => $row['product']->id]) }}" class="btn btn-sm btn-outline">Adjust</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No stock records found"
                                    :description="$hasFilters ? 'Try different filters or reset them.' : 'Add products to begin tracking inventory.'"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="stock-table-footer">
            {{ $products->links('stock.partials.pagination') }}
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/stock.js') }}" defer></script>
@endpush
