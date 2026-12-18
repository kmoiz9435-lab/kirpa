@extends('layouts.admin')

@section('title', 'Unit Details — ProWave Technologies')
@section('page_title', 'Units')
@section('page_subtitle', 'Unit details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/taxonomy.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="{{ $unit->unit_name }}" subtitle="Short name: {{ $unit->short_name }}">
        <x-slot:actions>
            <a href="{{ route('units.edit', $unit) }}" class="btn btn-primary">Edit unit</a>
            <a href="{{ route('units.index') }}" class="btn btn-outline">&larr; Back to units</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('taxonomy.partials.flash')

    <section class="card taxonomy-detail-card" aria-label="Unit details">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Unit Information</h2>
                <p class="card-subtitle">Details and assigned product count.</p>
            </div>
            <div class="card-actions">
                <span class="status-badge status-badge--{{ $unit->status }}">
                    <span class="status-badge-dot" aria-hidden="true"></span>
                    {{ ucfirst($unit->status) }}
                </span>
            </div>
        </div>
        <div class="card-body">
            <dl class="detail-grid">
                <div><dt>Unit name</dt><dd>{{ $unit->unit_name }}</dd></div>
                <div><dt>Short name</dt><dd><code class="record-code">{{ $unit->short_name }}</code></dd></div>
                <div><dt>Products assigned</dt><dd>{{ $products->total() }}</dd></div>
                <div><dt>Description</dt><dd>{{ $unit->description ?: '—' }}</dd></div>
                <div><dt>Created</dt><dd>{{ $unit->created_at?->format('d M Y, H:i') }}</dd></div>
                <div><dt>Last updated</dt><dd>{{ $unit->updated_at?->format('d M Y, H:i') }}</dd></div>
            </dl>
        </div>
    </section>

    <section class="card taxonomy-card" aria-label="Products using this unit">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Products Using this Unit</h2>
                <p class="card-subtitle">{{ $products->total() }} product{{ $products->total() === 1 ? '' : 's' }}</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table taxonomy-table">
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">SKU</th>
                        <th scope="col">Category</th>
                        <th scope="col" class="text-right">Sale Price</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr>
                            <td><span class="record-name">{{ $product->product_name }}</span></td>
                            <td><code class="record-code">{{ $product->sku }}</code></td>
                            <td>{{ $product->category?->category_name ?? '—' }}</td>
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
                                    description="Products added with this unit will appear here."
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
