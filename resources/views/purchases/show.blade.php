@extends('layouts.admin')

@section('title', 'Purchase Invoice — TradeAxis BMS')
@section('page_title', 'Purchases')
@section('page_subtitle', 'Purchase details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Invoice {{ $purchase->invoice_number }}" subtitle="Supplier: {{ $purchase->party?->party_name ?? '—' }}">
        <x-slot:actions>
            <a href="{{ route('purchases.print', $purchase) }}" class="btn btn-primary" target="_blank" rel="noopener">Print invoice</a>
            @if (! $purchase->isCancelled())
                <a href="{{ route('purchases.edit', $purchase) }}" class="btn btn-outline">Edit</a>
                <form method="POST" action="{{ route('purchases.cancel', $purchase) }}" id="cancel-purchase-detail">
                    @csrf
                    <button type="button" class="btn btn-danger js-cancel-purchase"
                            data-form="cancel-purchase-detail"
                            data-invoice="{{ $purchase->invoice_number }}">Cancel purchase</button>
                </form>
            @endif
            <a href="{{ route('purchases.index') }}" class="btn btn-outline">&larr; Back to purchases</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('purchases.partials.flash')

    <div class="purchase-profile-grid">
        <section class="card" aria-label="Invoice information">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Invoice Information</h2>
                    <p class="card-subtitle">Header details and current statuses.</p>
                </div>
                <div class="card-actions">
                    <span class="pay-badge pay-badge--{{ $purchase->payment_status }}">{{ ucfirst($purchase->payment_status) }}</span>
                    <span class="status-badge status-badge--{{ $purchase->isCancelled() ? 'inactive' : 'active' }}">
                        <span class="status-badge-dot" aria-hidden="true"></span>
                        {{ ucfirst($purchase->status) }}
                    </span>
                </div>
            </div>
            <div class="card-body">
                <dl class="detail-grid">
                    <div><dt>Invoice number</dt><dd><code class="record-code">{{ $purchase->invoice_number }}</code></dd></div>
                    <div><dt>Purchase date</dt><dd>{{ $purchase->purchase_date?->format('d M Y') }}</dd></div>
                    <div><dt>Supplier</dt><dd>{{ $purchase->party?->party_name ?? '—' }} ({{ $purchase->party?->party_code ?? '—' }})</dd></div>
                    <div><dt>Notes</dt><dd>{{ $purchase->notes ?: '—' }}</dd></div>
                </dl>
            </div>
        </section>

        <section class="card" aria-label="Payment summary">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Payment Summary</h2>
                    <p class="card-subtitle">Payable increases by the outstanding amount only.</p>
                </div>
            </div>
            <div class="card-body">
                <dl class="total-list total-list--result">
                    <div><dt>Subtotal</dt><dd>{{ number_format((float) $purchase->subtotal, 2) }}</dd></div>
                    <div><dt>Discount</dt><dd>{{ number_format((float) $purchase->discount_amount, 2) }}</dd></div>
                    <div class="total-grand"><dt>Grand total</dt><dd>{{ number_format((float) $purchase->grand_total, 2) }}</dd></div>
                    <div><dt>Paid amount</dt><dd>{{ number_format((float) $purchase->paid_amount, 2) }}</dd></div>
                    <div><dt>Due amount</dt><dd>{{ number_format((float) $purchase->due_amount, 2) }}</dd></div>
                </dl>
            </div>
        </section>
    </div>

    <section class="card purchase-detail-card" aria-label="Purchased products">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Products</h2>
                <p class="card-subtitle">{{ $purchase->items->count() }} line item(s)</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table purchase-table">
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
                    @forelse ($purchase->items as $index => $item)
                        <tr>
                            <td class="numeric">{{ $index + 1 }}</td>
                            <td><span class="record-name">{{ $item->product?->product_name ?? '—' }}</span></td>
                            <td><code class="record-code">{{ $item->product?->sku ?? '—' }}</code></td>
                            <td>{{ $item->product?->unit?->short_name ?? '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->quantity, 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->purchase_price, 2) }}</td>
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

    <section class="card purchase-detail-card" aria-label="Payment history">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Payment History</h2>
                <p class="card-subtitle">Payments linked to this invoice and its supplier.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table purchase-table">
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
                    @forelse ($purchase->payments as $payment)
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
                                    description="This is a credit purchase. Payments recorded against the invoice will appear here."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @include('purchases.partials.cancel-modal')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/purchases.js') }}" defer></script>
@endpush
