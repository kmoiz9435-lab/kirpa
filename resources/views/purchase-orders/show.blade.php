@extends('layouts.admin')

@section('title', 'Purchase Order '.$order->order_number.' — ProWave Technologies')
@section('page_title', 'Purchase Orders')
@section('page_subtitle', $order->order_number)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}?v={{ filemtime(public_path('assets/css/purchases.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/invoice-sheet.css') }}?v={{ filemtime(public_path('assets/css/invoice-sheet.css')) }}">
@endpush

@section('content')
    <div class="invoice-compact-header">
        <x-admin.page-header :title="'Purchase Order '.$order->order_number">
            <x-slot:actions>
                @if (in_array($order->status, ['pending', 'confirmed', 'partial'], true))
                    <a href="{{ route('purchases.create', ['purchase_order_id' => $order->id]) }}" class="btn btn-primary btn-sm">Convert to Purchase</a>
                    @if ($order->status !== 'partial')
                        <form method="POST" action="{{ route('purchase-orders.cancel', $order) }}" style="display:inline;" onsubmit="return confirm('Cancel this Purchase Order?');">
                            @csrf
                            <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
                        </form>
                    @endif
                @elseif ($order->status === 'converted' && $order->purchase_id)
                    <a href="{{ route('purchases.show', $order->purchase_id) }}" class="btn btn-primary btn-sm">View Purchase Invoice</a>
                @endif
                <a href="{{ route('purchase-orders.index') }}" class="btn btn-outline btn-sm">&larr; Back</a>
            </x-slot:actions>
        </x-admin.page-header>
    </div>

    @include('purchases.partials.flash')

    @php
        $totalOrdered = (float) $order->items->sum('quantity');
        $totalReceived = (float) $order->items->sum('received_quantity');
        $totalRemaining = max(0.0, round($totalOrdered - $totalReceived, 3));
    @endphp

    <section class="card invoice-sheet-card" aria-label="Purchase order">
        <div class="invoice-meta-split">
            <div>
                <div class="invoice-meta-head">
                    <code class="record-code invoice-meta-number">{{ $order->order_number }}</code>
                    <span class="invoice-meta-date">{{ $order->order_date?->format('d M Y') }}</span>
                    <span class="status-badge status-badge--{{ $order->status === 'converted' ? 'active' : ($order->status === 'cancelled' ? 'inactive' : 'pending') }}">
                        <span class="status-badge-dot" aria-hidden="true"></span>
                        {{ ucfirst($order->status) }}
                    </span>
                    @if ($order->expected_date)
                        <span class="due-pill due-pill--upcoming">Expected {{ $order->expected_date->format('d M Y') }}</span>
                    @endif
                </div>

                <dl class="invoice-meta-grid">
                    <div>
                        <dt>Supplier</dt>
                        <dd>
                            {{ $order->party?->party_name ?? '—' }}
                            <span class="invoice-meta-sub">
                                {{ $order->party?->party_code ?? '—' }}
                                @if ($order->party?->mobile) &middot; {{ $order->party->mobile }} @endif
                            </span>
                        </dd>
                    </div>

                    <div>
                        <dt>Broker</dt>
                        <dd>{{ $order->broker?->broker_name ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt>Created By</dt>
                        <dd>{{ $order->user?->name ?? '—' }}</dd>
                    </div>

                    @if ($order->notes)
                        <div>
                            <dt>Notes</dt>
                            <dd>{{ $order->notes }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            <dl class="invoice-meta-totals" aria-label="Order totals">
                <div><dt>Subtotal</dt><dd>{{ number_format((float) $order->subtotal, 2) }}</dd></div>
                <div><dt>Discount</dt><dd>{{ number_format((float) $order->discount_amount, 2) }}</dd></div>
                <div class="invoice-row-grand"><dt>Grand total</dt><dd>{{ number_format((float) $order->grand_total, 2) }}</dd></div>
                <div><dt>Ordered qty</dt><dd>{{ number_format($totalOrdered, 3) }}</dd></div>
                <div><dt>Received qty</dt><dd>{{ number_format($totalReceived, 3) }}</dd></div>
                <div><dt>Remaining qty</dt><dd>{{ number_format($totalRemaining, 3) }}</dd></div>
            </dl>
        </div>

        <div class="table-responsive">
            <table class="data-table purchase-table invoice-detail-table">
                <thead>
                    <tr>
                        <th scope="col" class="text-center">#</th>
                        <th scope="col">Product</th>
                        <th scope="col">SKU</th>
                        <th scope="col">Unit</th>
                        <th scope="col" class="text-right">Ordered</th>
                        <th scope="col" class="text-right">Received</th>
                        <th scope="col" class="text-right">Remaining</th>
                        <th scope="col" class="text-right">Price</th>
                        <th scope="col" class="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $index => $item)
                        @php $rem = $item->remainingQuantity(); @endphp
                        <tr>
                            <td class="text-center numeric">{{ $index + 1 }}</td>
                            <td><span class="record-name">{{ $item->product?->product_name ?? '—' }}</span></td>
                            <td><code class="record-code">{{ $item->product?->sku ?? '—' }}</code></td>
                            <td>{{ $item->unit_name ?: ($item->product?->unit?->short_name ?? '—') }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->quantity, 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->received_quantity, 3) }}</td>
                            <td class="text-right numeric"><strong>{{ number_format($rem, 3) }}</strong></td>
                            <td class="text-right numeric">{{ number_format((float) $item->unit_price, 2) }}</td>
                            <td class="text-right numeric"><strong>{{ number_format((float) $item->total, 2) }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @if ($order->purchases->isNotEmpty())
        <section class="card invoice-payments-card" aria-label="Purchase invoices">
            <div class="card-header card-header--tight">
                <div class="card-header-text">
                    <h2 class="card-title">Purchase Invoices ({{ $order->purchases->count() }})</h2>
                </div>
            </div>
            <div class="table-responsive">
                <table class="data-table purchase-table invoice-detail-table">
                    <thead>
                        <tr>
                            <th scope="col">Invoice #</th>
                            <th scope="col">Date</th>
                            <th scope="col">Truck No</th>
                            <th scope="col" class="text-right">Grand Total</th>
                            <th scope="col" class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($order->purchases as $pur)
                            <tr>
                                <td><a href="{{ route('purchases.show', $pur) }}" class="record-code">{{ $pur->invoice_number }}</a></td>
                                <td class="numeric">{{ $pur->purchase_date?->format('d M Y') }}</td>
                                <td>{{ $pur->truck_no ?? '—' }}</td>
                                <td class="text-right numeric"><strong>{{ number_format((float) $pur->grand_total, 2) }}</strong></td>
                                <td class="text-right"><a href="{{ route('purchases.show', $pur) }}" class="btn btn-sm btn-outline">View</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection
