@extends('layouts.admin')

@section('title', 'Stock Valuation — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Weighted average valuation')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Stock Valuation" subtitle="Inventory value based on weighted average cost.">
        <x-slot:actions>
            <a href="{{ route('stock.current') }}" class="btn btn-outline">Current stock</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <section class="card valuation-formula" aria-label="Valuation formula">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Costing Method</h2>
                <p class="card-subtitle">Only purchase costs are used — sale prices never enter inventory valuation.</p>
            </div>
            <div class="card-actions"><span class="badge badge-subtle">Weighted average</span></div>
        </div>
        <div class="card-body">
            <p class="formula-line"><strong>Opening value</strong> = opening stock &times; product purchase price</p>
            <p class="formula-line"><strong>Purchase value</strong> = &Sigma; (confirmed purchase quantity &times; item purchase price)</p>
            <p class="formula-line"><strong>Average cost</strong> = (opening value + purchase value) / (opening quantity + purchased quantity)</p>
            <p class="formula-line"><strong>Stock value</strong> = on-hand quantity &times; average cost</p>
            <p class="formula-note">Cancelled purchases are excluded; edited purchases keep only their current lines. The product purchase price is used as the opening cost proxy because no separate opening cost column exists.</p>
            <p class="formula-total">Total inventory value: <strong>{{ number_format($totalValue, 2) }}</strong></p>
        </div>
    </section>

    <section class="card stock-card" aria-label="Product valuations">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Valuation by Product</h2>
                <p class="card-subtitle">{{ $products->total() }} product(s)</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">SKU</th>
                        <th scope="col">Category</th>
                        <th scope="col" class="text-right">On Hand</th>
                        <th scope="col" class="text-right">Average Cost</th>
                        <th scope="col" class="text-right">Stock Value</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $row)
                        <tr>
                            <td><span class="record-name">{{ $row['product']->product_name }}</span></td>
                            <td><code class="record-code">{{ $row['product']->sku }}</code></td>
                            <td>{{ $row['product']->category?->category_name ?? '—' }}</td>
                            <td class="text-right numeric">{{ number_format($row['quantity'], 3) }}</td>
                            <td class="text-right numeric">{{ number_format($row['average'], 4) }}</td>
                            <td class="text-right numeric">{{ number_format($row['value'], 2) }}</td>
                            <td><a href="{{ route('stock.products.show', $row['product']) }}" class="btn btn-sm btn-outline">Details</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="table-empty-cell">No products to value.</td></tr>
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
