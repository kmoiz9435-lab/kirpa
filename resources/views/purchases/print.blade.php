<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Purchase Invoice {{ $purchase->invoice_number }} — ProWave Technologies</title>
    <link rel="stylesheet" href="{{ asset('assets/css/purchase-print.css') }}?v={{ filemtime(public_path('assets/css/purchase-print.css')) }}">
</head>
<body>
    <div class="invoice-sheet">
        <header class="invoice-header">
            <x-company.header />
            <div class="invoice-title-block">
                <h2>Purchase Invoice</h2>
                <p><strong>{{ $purchase->invoice_number }}</strong></p>
                <p>Date: {{ $purchase->purchase_date?->format('d M Y') }}</p>
                @if ($purchase->truck_no)
                    <p>Truck No: {{ $purchase->truck_no }}</p>
                @endif
                @if ($purchase->due_date)
                    <p>Due Date: {{ $purchase->due_date->format('d M Y') }}@if ($purchase->credit_days !== null) ({{ $purchase->credit_days }}d)@endif</p>
                @endif
                <p>Status: {{ ucfirst($purchase->status) }}</p>
            </div>
        </header>

        <section class="invoice-party">
            <div>
                <h3>Supplier</h3>
                <p><strong>{{ $purchase->party?->party_name ?? '—' }}</strong></p>
                @if ($purchase->party?->party_code)
                    <p>{{ $purchase->party->party_code }}</p>
                @endif
                @if ($purchase->party?->address)
                    <p>{{ $purchase->party->address }}</p>
                @endif
                @if ($purchase->party?->city)
                    <p>{{ $purchase->party->city }}</p>
                @endif
                @if ($purchase->party?->mobile)
                    <p>Mobile: {{ $purchase->party->mobile }}</p>
                @endif
                @if ($purchase->party?->email)
                    <p>Email: {{ $purchase->party->email }}</p>
                @endif
                @if ($purchase->broker)
                    <p>Broker: {{ $purchase->broker->broker_name }}</p>
                @endif
                @if ($purchase->user)
                    <p>Created By: {{ $purchase->user->name }}</p>
                @endif
            </div>
            <div class="invoice-amounts">
                <p><span>Grand total</span><strong>{{ number_format((float) $purchase->grand_total, 2) }}</strong></p>
                <p><span>Paid</span><strong>{{ number_format((float) $purchase->paid_amount, 2) }}</strong></p>
                <p><span>Due</span><strong>{{ number_format((float) $purchase->due_amount, 2) }}</strong></p>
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
                @foreach ($purchase->items as $index => $item)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $item->product?->product_name ?? '—' }}</td>
                        <td>{{ $item->product?->sku ?? '—' }}</td>
                        <td>{{ $item->unit_name ?: ($item->product?->unit?->short_name ?? '—') }}</td>
                        <td class="num">{{ number_format((float) $item->quantity, 3) }}</td>
                        <td class="num">{{ number_format((float) $item->purchase_price, 2) }}</td>
                        <td class="num">{{ number_format((float) $item->discount, 2) }}</td>
                        <td class="num">{{ number_format((float) $item->total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <section class="invoice-totals">
            <div><span>Subtotal</span><span>{{ number_format((float) $purchase->subtotal, 2) }}</span></div>
            <div><span>Discount ({{ $purchase->discount_type === 'percent' ? $purchase->discount_value.'%' : 'fixed' }})</span><span>{{ number_format((float) $purchase->discount_amount, 2) }}</span></div>
            @if ((float) ($purchase->freight_charges ?? 0) > 0)
                <div><span>Freight charges</span><span>{{ number_format((float) $purchase->freight_charges, 2) }}</span></div>
            @endif
            @if ((float) ($purchase->other_charges ?? 0) > 0)
                <div><span>Other charges</span><span>{{ number_format((float) $purchase->other_charges, 2) }}</span></div>
            @endif
            <div class="invoice-grand"><span>Grand total</span><span>{{ number_format((float) $purchase->grand_total, 2) }}</span></div>
            <div><span>Paid amount</span><span>{{ number_format((float) $purchase->paid_amount, 2) }}</span></div>
            <div><span>Due amount</span><span>{{ number_format((float) $purchase->due_amount, 2) }}</span></div>
        </section>

        @if ($purchase->notes)
            <section class="invoice-notes">
                <h3>Notes</h3>
                <p>{{ $purchase->notes }}</p>
            </section>
        @endif

        <footer class="invoice-footer">
            <div><span>Prepared by</span><span class="invoice-signature"></span></div>
            <div><span>Supplier acknowledgement</span><span class="invoice-signature"></span></div>
            <p class="invoice-footnote">Powered by ProWave Technologies &middot; +923259385085 &middot; {{ now()->format('d M Y H:i') }}</p>
        </footer>
    </div>

    <div class="invoice-actions no-print">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
        <a href="{{ route('purchases.show', $purchase) }}">Back to invoice</a>
    </div>
</body>
</html>
