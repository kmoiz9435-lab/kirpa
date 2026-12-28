<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sale Invoice {{ $sale->invoice_number }} — ProWave Technologies</title>
    <link rel="stylesheet" href="{{ asset('assets/css/sale-print.css') }}?v={{ filemtime(public_path('assets/css/sale-print.css')) }}">
</head>
<body>
    <div class="invoice-actions no-print" style="display:flex; justify-content:flex-end; gap:8px; margin-bottom:12px;">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
        <a href="{{ route('sales.show', $sale) }}">Back to invoice</a>
    </div>

    <div class="invoice-sheet">
        <header class="invoice-header">
            <x-company.header />
            <div class="invoice-title-block">
                <h2>Sale Invoice</h2>
                <p><strong>{{ $sale->invoice_number }}</strong></p>
                <p>Date: {{ $sale->sale_date?->format('d M Y') }}</p>
                @if ($sale->truck_no)
                    <p>Truck No: {{ $sale->truck_no }}</p>
                @endif
                @if ($sale->gari_name)
                    <p>Vehicle Name: {{ $sale->gari_name }}</p>
                @endif
                @if ($sale->due_date)
                    <p>Due Date: {{ $sale->due_date->format('d M Y') }}@if ($sale->credit_days !== null) ({{ $sale->credit_days }}d)@endif</p>
                @endif
                <p>Status: {{ ucfirst($sale->status) }}</p>
            </div>
        </header>

        <section class="invoice-party">
            <div>
                <h3>Customer</h3>
                <p><strong>{{ $sale->party?->party_name ?? '—' }}</strong></p>
                @if ($sale->party?->party_code)
                    <p>{{ $sale->party->party_code }}</p>
                @endif
                @if ($sale->party?->address)
                    <p>{{ $sale->party->address }}</p>
                @endif
                @if ($sale->party?->city)
                    <p>{{ $sale->party->city }}</p>
                @endif
                @if ($sale->party?->mobile)
                    <p>Mobile: {{ $sale->party->mobile }}</p>
                @endif
                @if ($sale->party?->email)
                    <p>Email: {{ $sale->party->email }}</p>
                @endif
                @if ($sale->broker)
                    <p>Broker: {{ $sale->broker->broker_name }}</p>
                @endif
                @if ($sale->user)
                    <p>Created By: {{ $sale->user->name }}</p>
                @endif
            </div>
            <div class="invoice-amounts">
                <p><span>Grand total</span><strong>{{ number_format((float) $sale->grand_total, 2) }}</strong></p>
                <p><span>Paid</span><strong>{{ number_format((float) $sale->paid_amount, 2) }}</strong></p>
                <p><span>Due</span><strong>{{ number_format((float) $sale->due_amount, 2) }}</strong></p>
            </div>
        </section>

        <table class="invoice-items">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Product</th>
                    <th>SKU</th>
                    <th>Unit</th>
                    <th class="num">Qty</th>
                    <th class="num">Price</th>
                    <th class="num">Discount</th>
                    <th class="num">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($sale->items as $index => $item)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $item->product?->product_name ?? '—' }}</td>
                        <td>{{ $item->product?->sku ?? '—' }}</td>
                        <td>{{ $item->unit_name ?: ($item->product?->unit?->short_name ?? '—') }}</td>
                        <td class="num">{{ number_format((float) $item->quantity, 3) }}</td>
                        <td class="num">{{ number_format((float) $item->sale_price, 2) }}</td>
                        <td class="num">{{ number_format((float) $item->discount, 2) }}</td>
                        <td class="num">{{ number_format((float) $item->total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <section class="invoice-totals">
            <div><span>Subtotal</span><span>{{ number_format((float) $sale->subtotal, 2) }}</span></div>
            <div><span>Discount ({{ $sale->discount_type === 'percent' ? $sale->discount_value.'%' : 'fixed' }})</span><span>{{ number_format((float) $sale->discount_amount, 2) }}</span></div>
            @if ((float) ($sale->freight_charges ?? 0) > 0)
                <div><span>Freight charges</span><span>{{ number_format((float) $sale->freight_charges, 2) }}</span></div>
            @endif
            @if ((float) ($sale->other_charges ?? 0) > 0)
                <div><span>Other charges</span><span>{{ number_format((float) $sale->other_charges, 2) }}</span></div>
            @endif
            @if ((float) ($sale->packing_amount ?? 0) > 0)
                <div><span>Packing amount</span><span>{{ number_format((float) $sale->packing_amount, 2) }}</span></div>
            @endif
            <div class="invoice-grand"><span>Grand total</span><span>{{ number_format((float) $sale->grand_total, 2) }}</span></div>
            <div><span>Paid amount</span><span>{{ number_format((float) $sale->paid_amount, 2) }}</span></div>
            <div><span>Due amount</span><span>{{ number_format((float) $sale->due_amount, 2) }}</span></div>
        </section>

        @if ($sale->notes)
            <section class="invoice-notes">
                <h3>Notes</h3>
                <p>{{ $sale->notes }}</p>
            </section>
        @endif

        <footer class="invoice-footer">
            <div><span>Prepared by</span><span class="invoice-signature"></span></div>
            <div><span>Customer acknowledgement</span><span class="invoice-signature"></span></div>
            <p class="invoice-footnote">Powered by ProWave Technologies &middot; +923259385085 &middot; {{ now()->format('d M Y H:i') }}</p>
        </footer>
    </div>
</body>
</html>
