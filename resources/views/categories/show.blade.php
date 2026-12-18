@extends('layouts.admin')

@section('title', 'Category Details — ProWave Technologies')
@section('page_title', 'Categories')
@section('page_subtitle', 'Category details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/taxonomy.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="{{ $category->category_name }}" subtitle="Category code: {{ $category->category_code }}">
        <x-slot:actions>
            <a href="{{ route('categories.edit', $category) }}" class="btn btn-primary">Edit category</a>
            <a href="{{ route('categories.index') }}" class="btn btn-outline">&larr; Back to categories</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('taxonomy.partials.flash')

    <section class="card taxonomy-detail-card" aria-label="Category details">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Category Information</h2>
                <p class="card-subtitle">Details and assigned product count.</p>
            </div>
            <div class="card-actions">
                <span class="status-badge status-badge--{{ $category->status }}">
                    <span class="status-badge-dot" aria-hidden="true"></span>
                    {{ ucfirst($category->status) }}
                </span>
            </div>
        </div>
        <div class="card-body">
            <dl class="detail-grid">
                <div><dt>Category name</dt><dd>{{ $category->category_name }}</dd></div>
                <div><dt>Category code</dt><dd><code class="record-code">{{ $category->category_code }}</code></dd></div>
                <div><dt>Products assigned</dt><dd>{{ $products->total() }}</dd></div>
                <div><dt>Description</dt><dd>{{ $category->description ?: '—' }}</dd></div>
                <div><dt>Created</dt><dd>{{ $category->created_at?->format('d M Y, H:i') }}</dd></div>
                <div><dt>Last updated</dt><dd>{{ $category->updated_at?->format('d M Y, H:i') }}</dd></div>
            </dl>
        </div>
    </section>

    <section class="card taxonomy-card" aria-label="Products in this category">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Products in this Category</h2>
                <p class="card-subtitle">{{ $products->total() }} product{{ $products->total() === 1 ? '' : 's' }}</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table taxonomy-table">
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">SKU</th>
                        <th scope="col">Unit</th>
                        <th scope="col" class="text-right">Sale Price</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr>
                            <td><span class="record-name">{{ $product->product_name }}</span></td>
                            <td><code class="record-code">{{ $product->sku }}</code></td>
                            <td>{{ $product->unit?->unit_name ?? '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $product->sale_price, 2) }}</td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('products.edit', $product) }}" class="btn btn-sm btn-outline">Edit product</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No products assigned"
                                    description="Products added with this category will appear here."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="taxonomy-table-footer">
            {{ $products->links('taxonomy.partials.pagination', ['label' => 'products']) }}
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/taxonomy.js') }}" defer></script>
@endpush
