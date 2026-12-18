@extends('layouts.admin')

@section('title', 'Products — ProWave Technologies')
@section('page_title', 'Products')
@section('page_subtitle', 'Product catalogue & inventory')

@push('styles')
    {{-- Shared button/table/component styles from the existing dashboard shell --}}
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/products.css') }}">
@endpush

@section('content')
    <x-admin.page-header
        title="Product Catalog"
        subtitle="Manage products, pricing, and stock levels from one place."
    >
        <x-slot:actions>
            <a href="{{ route('products.create') }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="12" y1="5" x2="12" y2="19" />
                    <line x1="5" y1="12" x2="19" y2="12" />
                </svg>
                <span>Add Product</span>
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('products.partials.flash')

    <section class="card product-card" aria-label="Product list">
        <div class="card-header product-card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Products</h2>
                <p class="card-subtitle">{{ $products->total() }} product{{ $products->total() === 1 ? '' : 's' }} in the catalogue</p>
            </div>
            <div class="card-actions">
                <span class="badge badge-subtle">Catalogue</span>
            </div>
        </div>

        <form method="GET" action="{{ route('products.index') }}" class="product-filters" id="productFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="productSearch" class="sr-only">Search products</label>
                <svg class="filter-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8" />
                    <line x1="21" y1="21" x2="16.65" y2="16.65" />
                </svg>
                <input
                    type="search"
                    id="productSearch"
                    name="search"
                    class="filter-input filter-input--search"
                    value="{{ $search }}"
                    placeholder="Search name or item code"
                    autocomplete="off"
                >
            </div>

            <div class="filter-field">
                <label for="categoryFilter" class="sr-only">Filter by category</label>
                <select id="categoryFilter" name="category_id" class="filter-input js-auto-submit">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->category_name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="filter-field">
                <label for="statusFilter" class="sr-only">Filter by status</label>
                <select id="statusFilter" name="status" class="filter-input js-auto-submit">
                    <option value="">All statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('products.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table product-table">
                <thead>
                    <tr>
                        <th scope="col" class="col-image">Image</th>
                        <th scope="col">Product Name</th>
                        <th scope="col">Item Code</th>
                        <th scope="col">Category</th>
                        <th scope="col">Unit</th>
                        <th scope="col" class="text-right">Purchase Price</th>
                        <th scope="col" class="text-right">Sale Price</th>
                        <th scope="col" class="text-right">Current Stock</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                        @php
                            $quantity = (float) ($product->stock?->quantity ?? 0);
                            $stockTone = $quantity <= 0 ? 'out' : ($product->is_low_stock ? 'low' : 'ok');
                        @endphp
                        <tr>
                            <td>
                                <img
                                    class="product-thumb"
                                    src="{{ $product->image_url ?: asset('assets/images/product-placeholder.svg') }}"
                                    alt="{{ $product->product_name }}"
                                    loading="lazy"
                                >
                            </td>
                            <td>
                                <span class="product-name">{{ $product->product_name }}</span>
                                @if ($product->description)
                                    <span class="product-subtitle">{{ \Illuminate\Support\Str::limit($product->description, 48) }}</span>
                                @endif
                            </td>
                            <td><code class="product-code">{{ $product->sku }}</code></td>
                            <td>{{ $product->category?->category_name ?? '—' }}</td>
                            <td>{{ $product->unit?->unit_name ?? '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $product->purchase_price, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $product->sale_price, 2) }}</td>
                            <td class="text-right numeric">
                                <span class="stock-badge stock-badge--{{ $stockTone }}">
                                    {{ number_format($quantity, 3) }}
                                </span>
                            </td>
                            <td>
                                <span class="status-badge status-badge--{{ $product->status }}">
                                    <span class="status-badge-dot" aria-hidden="true"></span>
                                    {{ ucfirst($product->status) }}
                                </span>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('products.edit', $product) }}" class="btn btn-sm btn-outline" aria-label="Edit {{ $product->product_name }}">Edit</a>
                                    <form id="delete-product-{{ $product->id }}" method="POST" action="{{ route('products.destroy', $product) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-danger js-delete-product"
                                            data-form="delete-product-{{ $product->id }}"
                                            data-name="{{ $product->product_name }}"
                                            aria-label="Delete {{ $product->product_name }}"
                                        >Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No products found"
                                    :description="$hasFilters ? 'Try a different search term or reset the filters.' : 'Add your first product to start building the catalogue.'"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="product-table-footer">
            {{ $products->links('products.partials.pagination') }}
        </div>
    </section>

    <div class="modal-backdrop js-delete-modal" hidden>
        <div class="confirm-modal" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle" aria-describedby="deleteModalDescription">
            <div class="confirm-modal-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                    <line x1="12" y1="9" x2="12" y2="13" />
                    <line x1="12" y1="17" x2="12.01" y2="17" />
                </svg>
            </div>
            <h2 class="confirm-modal-title" id="deleteModalTitle">Delete product?</h2>
            <p class="confirm-modal-text" id="deleteModalDescription">
                <strong class="js-delete-name"></strong> will be permanently removed. Products with sales or purchase transactions cannot be deleted.
            </p>
            <div class="confirm-modal-actions">
                <button type="button" class="btn btn-outline js-cancel-delete">Cancel</button>
                <button type="button" class="btn btn-danger js-confirm-delete">Delete product</button>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/products.js') }}" defer></script>
@endpush
