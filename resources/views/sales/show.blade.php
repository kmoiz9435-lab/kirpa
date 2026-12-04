@extends('layouts.admin')

@section('title', 'Sale Invoice — TradeAxis BMS')
@section('page_title', 'Sales')
@section('page_subtitle', 'Sale details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Invoice {{ $sale->invoice_number }}" subtitle="Customer: {{ $sale->party?->party_name ?? '—' }}">
        <x-slot:actions>
            <a href="{{ route('sales.print', $sale) }}" class="btn btn-primary" target="_blank" rel="noopener">Print invoice</a>
            @if (! $sale->isCancelled())
                <a href="{{ route('sales.edit', $sale) }}" class="btn btn-outline">Edit</a>
                <form method="POST" action="{{ route('sales.cancel', $sale) }}" id="cancel-sale-detail">
                    @csrf
                    <button type="button" class="btn btn-danger js-cancel-sale"
                            data-form="cancel-sale-detail"
                            data-invoice="{{ $sale->invoice_number }}">Cancel sale</button>
                </form>
            @endif
            <a href="{{ route('sales.index') }}" class="btn btn-outline">&larr; Back to sales</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('sales.partials.flash')

    <div class="sale-profile-grid">
        <section class="card" aria-label="Invoice information">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Invoice Information</h2>
                    <p class="card-subtitle">Header details and current statuses.</p>
                </div>
                <div class="card-actions">
                    <span class="pay-badge pay-badge--{{ $sale->payment_status }}">{{ ucfirst($sale->payment_status) }}</span>
                    <span class="status-badge status-badge--{{ $sale->isCancelled() ? 'inactive' : 'active' }}">
                        <span class="status-badge-dot" aria-hidden="true"></span>
                        {{ ucfirst($sale->status) }}
                    </span>
                </div>
            </div>
            <div class="card-body">
                <dl class="detail-grid">
                    <div><dt>Invoice number</dt><dd><code class="record-code">{{ $sale->invoice_number }}</code></dd></div>
                    <div><dt>Sale date</dt><dd>{{ $sale->sale_date?->format('d M Y') }}</dd></div>
                    <div><dt>Customer</dt><dd>{{ $sale->party?->party_name ?? '—' }} ({{ $sale->party?->party_code ?? '—' }})</dd></div>
                    <div><dt>Notes</dt><dd>{{ $sale->notes ?: '—' }}</dd></div>
                </dl>
            </div>
        </section>

        <section class="card" aria-label="Payment summary">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Payment Summary</h2>
                    <p class="card-subtitle">Receivable increases by the outstanding amount only.</p>
                </div>
            </div>
            <div class="card-body">
                <dl class="total-list total-list--result">
                    <div><dt>Subtotal</dt><dd>{{ number_format((float) $sale->subtotal, 2) }}</dd></div>
                    <div><dt>Discount</dt><dd>{{ number_format((float) $sale->discount_amount, 2) }}</dd></div>
                    <div class="total-grand"><dt>Grand total</dt><dd>{{ number_format((float) $sale->grand_total, 2) }}</dd></div>
                    <div><dt>Paid amount</dt><dd>{{ number_format((float) $sale->paid_amount, 2) }}</dd></div>
                    <div><dt>Due amount</dt><dd>{{ number_format((float) $sale->due_amount, 2) }}</dd></div>
                </dl>
            </div>
        </section>
    </div>

    <section class="card sale-detail-card" aria-label="Sold products">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Products</h2>
                <p class="card-subtitle">{{ $sale->items->count() }} line item(s)</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table sale-table">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Product</th>
                        <th scope="col">SKU</th>
                        <th scope="col">Unit</th>
                        <th scope="col" class="text-right">Quantity</th>
                        <th scope="col" class="text-right">Price</th>
                        <th scope="col" class="text-right">Discount</th>
                        <th scope="col" class="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sale->items as $index => $item)
                        <tr>
                            <td class="numeric">{{ $index + 1 }}</td>
                            <td><span class="record-name">{{ $item->product?->product_name ?? '—' }}</span></td>
                            <td><code class="record-code">{{ $item->product?->sku ?? '—' }}</code></td>
                            <td>{{ $item->product?->unit?->short_name ?? '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->quantity, 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->sale_price, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->discount, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->total, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="table-empty-cell">No line items recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card sale-detail-card" aria-label="Payment history">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Payment History</h2>
                <p class="card-subtitle">Payments linked to this invoice and its customer.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table sale-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Method</th>
                        <th scope="col">Reference</th>
                        <th scope="col" class="text-right">Amount</th>
                        <th scope="col">Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sale->payments as $payment)
                        <tr>
                            <td class="numeric">{{ $payment->payment_date?->format('d M Y') }}</td>
                            <td>{{ ucfirst($payment->method) }}</td>
                            <td>{{ $payment->reference ?: '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $payment->amount, 2) }}</td>
                            <td>{{ $payment->notes ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No payment received"
                                    description="This is a credit sale. Payments recorded against the invoice will appear here."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @include('sales.partials.cancel-modal')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/sales.js') }}" defer></script>
@endpush
