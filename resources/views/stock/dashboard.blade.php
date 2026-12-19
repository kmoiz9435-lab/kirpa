@extends('layouts.admin')

@section('title', 'Stock Dashboard — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Inventory overview')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Stock and Inventory" subtitle="Live quantities, valuation and movement history.">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('stock.current') }}" class="btn btn-primary">Current Stock</a>
                <a href="{{ route('stock.opening.index') }}" class="btn btn-outline">Opening Stock</a>
                <a href="{{ route('warehouses.index') }}" class="btn btn-outline">Warehouses</a>
                <a href="{{ route('stock.transfers.index') }}" class="btn btn-outline">Transfers</a>
                <a href="{{ route('stock.cleanings.index') }}" class="btn btn-outline">Stock Cleaning</a>
                <a href="{{ route('stock.movements') }}" class="btn btn-outline">Movements</a>
                <a href="{{ route('stock.adjustments.create') }}" class="btn btn-outline">Adjust Stock</a>
                <a href="{{ route('stock.valuation') }}" class="btn btn-outline">Valuation</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <section class="stock-kpi-grid" aria-label="Stock summary">
        <x-admin.kpi-card label="Total Products" :value="(string) $cards['products']" note="Registered catalogue items" tone="blue" />
        <x-admin.kpi-card label="Total Stock Units" :value="number_format($cards['units'], 3)" note="On-hand quantity across products" tone="indigo" />
        <x-admin.kpi-card label="Total Stock Value" :value="number_format($cards['value'], 2)" note="Weighted average cost valuation" tone="emerald" />
        <x-admin.kpi-card label="Low Stock Products" :value="(string) $cards['low']" note="At or below minimum level" tone="amber" />
        <x-admin.kpi-card label="Out of Stock Products" :value="(string) $cards['out']" note="Zero on-hand quantity" tone="rose" />
        <x-admin.kpi-card label="Today's Stock In" :value="$cards['in']" note="Receipts recorded today" tone="sky" />
        <x-admin.kpi-card label="Today's Stock Out" :value="$cards['out_today']" note="Dispatches recorded today" tone="slate" />
    </section>

    <section class="card stock-card" aria-label="Low and out of stock products">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Stock Alerts</h2>
                <p class="card-subtitle">Products at or below their minimum stock level, plus out-of-stock items.</p>
            </div>
            <div class="card-actions">
                <a href="{{ route('stock.current', ['status' => 'low']) }}" class="card-link">View all alerts</a>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">SKU</th>
                        <th scope="col">Category</th>
                        <th scope="col" class="text-right">Available</th>
                        <th scope="col" class="text-right">Minimum</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($alerts as $product)
                        <tr>
                            <td><span class="record-name">{{ $product->product_name }}</span></td>
                            <td><code class="record-code">{{ $product->sku }}</code></td>
                            <td>{{ $product->category?->category_name ?? '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) ($product->stock?->quantity ?? 0), 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $product->minimum_stock, 3) }}</td>
                            <td><span class="stock-badge stock-badge--out">{{ $product->stock?->quantity <= 0 ? 'Out of stock' : 'Low stock' }}</span></td>
                            <td><a href="{{ route('stock.products.show', $product) }}" class="btn btn-sm btn-outline">Details</a></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No stock alerts"
                                    description="Every product currently has stock above its minimum level."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card stock-card" aria-label="Recent stock movements">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Recent Stock Movements</h2>
                <p class="card-subtitle">Most recent entries in the auditable movement ledger.</p>
            </div>
            <div class="card-actions">
                <a href="{{ route('stock.movements') }}" class="card-link">Full history</a>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Date &amp; Time</th>
                        <th scope="col">Product</th>
                        <th scope="col">Transaction Type</th>
                        <th scope="col" class="text-right">In</th>
                        <th scope="col" class="text-right">Out</th>
                        <th scope="col" class="text-right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentMovements as $movement)
                        @php
                            $key = $movement->type;
                            if ($movement->reference_type === 'purchase_reversal') $key = 'purchase_reversal';
                            elseif ($movement->reference_type === 'sale_reversal') $key = 'sale_reversal';
                            elseif ($movement->type === 'adjustment') $key = $movement->quantity >= 0 ? 'adjustment_increase' : 'adjustment_decrease';
                        @endphp
                        <tr>
                            <td class="numeric">{{ $movement->occurred_at?->format('d M Y, H:i') ?? $movement->created_at?->format('d M Y, H:i') }}</td>
                            <td>{{ $movement->product?->product_name ?? '—' }}</td>
                            <td><span class="type-badge">{{ $labels[$key] ?? ucfirst(str_replace('_', ' ', $key)) }}</span></td>
                            <td class="text-right numeric">{{ (float) $movement->quantity > 0 ? number_format((float) $movement->quantity, 3) : '—' }}</td>
                            <td class="text-right numeric">{{ (float) $movement->quantity < 0 ? number_format(abs((float) $movement->quantity), 3) : '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $movement->balance_after, 3) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No movements yet"
                                    description="Opening stock, purchases, sales and adjustments will appear here."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/stock.js') }}" defer></script>
@endpush
