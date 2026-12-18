@extends('layouts.admin')

@section('title', 'Product Stock Details — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Product stock details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="{{ $product->product_name }}" subtitle="SKU: {{ $product->sku }}">
        <x-slot:actions>
            <a href="{{ route('stock.adjustments.create', ['product_id' => $product->id]) }}" class="btn btn-primary">Adjust stock</a>
            <a href="{{ route('stock.current') }}" class="btn btn-outline">&larr; Back to current stock</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <div class="stock-product-grid">
        <section class="card" aria-label="Stock position">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Stock Position</h2>
                    <p class="card-subtitle">Live quantity and valuation.</p>
                </div>
                <div class="card-actions">
                    <span class="stock-badge stock-badge--{{ $status }}">{{ ucfirst($status) }}</span>
                </div>
            </div>
            <div class="card-body">
                <dl class="detail-grid">
                    <div><dt>Available quantity</dt><dd>{{ number_format($quantity, 3) }} {{ $product->unit?->short_name }}</dd></div>
                    <div><dt>Minimum stock</dt><dd>{{ number_format((float) $product->minimum_stock, 3) }}</dd></div>
                    <div><dt>Opening stock</dt><dd>{{ number_format((float) $product->opening_stock, 3) }}</dd></div>
                    <div><dt>Average cost</dt><dd>{{ number_format($average, 4) }}</dd></div>
                    <div><dt>Stock value</dt><dd>{{ number_format($value, 2) }}</dd></div>
                    <div><dt>Category</dt><dd>{{ $product->category?->category_name ?? '—' }}</dd></div>
                </dl>
            </div>
        </section>

        <section class="card" aria-label="Consistency check">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Consistency Audit</h2>
                    <p class="card-subtitle">Opening stock + movements must equal current stock.</p>
                </div>
            </div>
            <div class="card-body">
                @if ($reconciliation && $reconciliation['consistent'])
                    <div class="alert alert-success" role="status">Reconciled. Expected {{ number_format($reconciliation['expected'], 3) }}, actual {{ number_format($reconciliation['actual'], 3) }}.</div>
                @else
                    <div class="alert alert-error" role="alert">Mismatch detected. Expected {{ number_format($reconciliation['expected'] ?? 0, 3) }}, actual {{ number_format($reconciliation['actual'] ?? 0, 3) }}.</div>
                @endif
                <p class="form-help">Run <code>php artisan stock:audit</code> to check every product.</p>
            </div>
        </section>
    </div>

    <section class="card stock-card" aria-label="Product movement history">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Movement History</h2>
                <p class="card-subtitle">Full ledger for this product.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table stock-table stock-table--movements">
                <thead>
                    <tr>
                        <th scope="col">Date &amp; Time</th>
                        <th scope="col">Transaction Type</th>
                        <th scope="col">Reference</th>
                        <th scope="col" class="text-right">In</th>
                        <th scope="col" class="text-right">Out</th>
                        <th scope="col" class="text-right">Balance</th>
                        <th scope="col">Description</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($movements as $movement)
                        @php
                            $key = $movement->type;
                            if ($movement->reference_type === 'purchase_reversal') $key = 'purchase_reversal';
                            elseif ($movement->reference_type === 'sale_reversal') $key = 'sale_reversal';
                            elseif ($movement->type === 'adjustment') $key = $movement->quantity >= 0 ? 'adjustment_increase' : 'adjustment_decrease';
                        @endphp
                        <tr>
                            <td class="numeric">{{ $movement->occurred_at?->format('d M Y, H:i') ?? $movement->created_at?->format('d M Y, H:i') }}</td>
                            <td><span class="type-badge">{{ $labels[$key] ?? ucfirst(str_replace('_', ' ', $key)) }}</span></td>
                            <td>{{ $movement->reference_type ? $movement->reference_type.' #'.$movement->reference_id : '—' }}</td>
                            <td class="text-right numeric">{{ (float) $movement->quantity > 0 ? number_format((float) $movement->quantity, 3) : '—' }}</td>
                            <td class="text-right numeric">{{ (float) $movement->quantity < 0 ? number_format(abs((float) $movement->quantity), 3) : '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $movement->balance_after, 3) }}</td>
                            <td>{{ $movement->note ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="table-empty-cell">No movements recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card stock-card" aria-label="Adjustment history">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Adjustment History</h2>
                <p class="card-subtitle">Controlled adjustments with reasons and audit users.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Type</th>
                        <th scope="col" class="text-right">Quantity</th>
                        <th scope="col" class="text-right">Previous</th>
                        <th scope="col" class="text-right">New</th>
                        <th scope="col">Reason</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($adjustments as $adjustment)
                        <tr>
                            <td class="numeric">{{ $adjustment->adjustment_date?->format('d M Y') }}</td>
                            <td>{{ ucfirst($adjustment->adjustment_type) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $adjustment->quantity, 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $adjustment->previous_quantity, 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $adjustment->new_quantity, 3) }}</td>
                            <td>{{ $adjustment->reason }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="table-empty-cell">No adjustments recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/stock.js') }}" defer></script>
@endpush
