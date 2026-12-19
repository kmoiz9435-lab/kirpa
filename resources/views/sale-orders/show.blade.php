@extends('layouts.admin')

@section('title', 'Sale Order '.$order->order_number.' — ProWave Technologies')
@section('page_title', 'Sale Orders')
@section('page_subtitle', $order->order_number)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
@endpush

@section('content')
    <x-admin.page-header :title="'Sale Order '.$order->order_number" :subtitle="'Customer: '.($order->party?->party_name ?? '—').' · Date: '.$order->order_date->format('d M Y')">
        <x-slot:actions>
            <div class="quick-actions">
                @if ($order->status === 'pending' || $order->status === 'confirmed')
                    <form method="POST" action="{{ route('sale-orders.convert', $order) }}" style="display:inline;">
                        @csrf
                        <button type="submit" class="btn btn-primary">Convert to Sale</button>
                    </form>
                    <form method="POST" action="{{ route('sale-orders.cancel', $order) }}" style="display:inline;" onsubmit="return confirm('Cancel this Sale Order?');">
                        @csrf
                        <button type="submit" class="btn btn-danger">Cancel Order</button>
                    </form>
                @elseif ($order->status === 'converted' && $order->sale_id)
                    <a href="{{ route('sales.show', $order->sale_id) }}" class="btn btn-primary">View Sale Invoice</a>
                @endif
                <a href="{{ route('sale-orders.index') }}" class="btn btn-outline">&larr; All Orders</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('sales.partials.flash')

    <section class="card">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Order Items ({{ ucfirst($order->status) }})</h2>
                <p class="card-subtitle">{{ $order->notes ?: 'No notes' }}</p>
            </div>
            <div class="card-actions">
                <strong>Total: {{ number_format((float) $order->grand_total, 2) }}</strong>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">Unit</th>
                        <th scope="col" class="text-right">Quantity</th>
                        <th scope="col" class="text-right">Unit Price</th>
                        <th scope="col" class="text-right">Line Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr>
                            <td>{{ $item->product?->product_name ?? '—' }}</td>
                            <td>{{ $item->unit_name ?? '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->quantity, 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->unit_price, 2) }}</td>
                            <td class="text-right numeric"><strong>{{ number_format((float) $item->total, 2) }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
