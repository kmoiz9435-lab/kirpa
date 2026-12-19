@extends('layouts.admin')

@section('title', 'Purchase Invoice — ProWave Technologies')
@section('page_title', 'Purchases')
@section('page_subtitle', 'Purchase invoice')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}?v={{ filemtime(public_path('assets/css/purchases.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/invoice-sheet.css') }}?v={{ filemtime(public_path('assets/css/invoice-sheet.css')) }}">
@endpush

@section('content')
    <div class="invoice-compact-header">
        <x-admin.page-header title="Purchase {{ $purchase->invoice_number }}">
            <x-slot:actions>
                @if (! $purchase->isCancelled() && (float) $purchase->due_amount > 0)
                    <a href="{{ route('payments.outgoing.create', ['party_id' => $purchase->party_id, 'amount' => number_format((float) $purchase->due_amount, 2, '.', '')]) }}"
                       class="btn btn-primary btn-sm">Pay now</a>
                @endif
                <a href="{{ route('purchases.print', $purchase) }}" class="btn btn-outline btn-sm" target="_blank" rel="noopener">Print invoice</a>
                @if (! $purchase->isCancelled())
                    <a href="{{ route('purchases.edit', $purchase) }}" class="btn btn-outline btn-sm">Edit</a>
                    <form method="POST" action="{{ route('purchases.cancel', $purchase) }}" id="cancel-purchase-detail">
                        @csrf
                        <button type="button" class="btn btn-danger btn-sm js-cancel-purchase"
                                data-form="cancel-purchase-detail"
                                data-invoice="{{ $purchase->invoice_number }}">Cancel</button>
                    </form>
                @endif
                <a href="{{ route('purchases.index') }}" class="btn btn-outline btn-sm">&larr; Back</a>
            </x-slot:actions>
        </x-admin.page-header>
    </div>

    @include('purchases.partials.flash')

    @php $dueState = \App\Services\PaymentReminderService::describeDueState($purchase); @endphp

    <section class="card invoice-sheet-card" aria-label="Purchase invoice">
        <div class="invoice-meta-split">
            <div>
                <div class="invoice-meta-head">
                    <code class="record-code invoice-meta-number">{{ $purchase->invoice_number }}</code>
                    <span class="invoice-meta-date">{{ $purchase->purchase_date?->format('d M Y') }}</span>
                    <span class="pay-badge pay-badge--{{ $purchase->payment_status }}">{{ ucfirst($purchase->payment_status) }}</span>
                    <span class="status-badge status-badge--{{ $purchase->isCancelled() ? 'inactive' : 'active' }}">
                        <span class="status-badge-dot" aria-hidden="true"></span>
                        {{ ucfirst($purchase->status) }}
                    </span>
                    @if ($dueState)
                        <span class="due-pill due-pill--{{ $dueState['status'] }}">{{ $dueState['badge'] }}</span>
                    @endif
                    @if ($purchase->is_pending_soda)
                        <span class="due-pill due-pill--overdue">Pending Soda</span>
                    @endif
                </div>

                <dl class="invoice-meta-grid">
                    <div>
                        <dt>Supplier</dt>
                        <dd>
                            {{ $purchase->party?->party_name ?? '—' }}
                            <span class="invoice-meta-sub">
                                {{ $purchase->party?->party_code ?? '—' }}
                                @if ($purchase->party?->mobile) &middot; {{ $purchase->party->mobile }} @endif
                            </span>
                        </dd>
                    </div>

                    <div>
                        <dt>Broker</dt>
                        <dd>
                            @if ($purchase->broker)
                                <a href="{{ route('brokers.show', $purchase->broker) }}" class="record-code">{{ $purchase->broker->broker_name }}</a>
                                <span class="invoice-meta-sub">
                                    Commission: {{ number_format((float) $purchase->broker_commission_amount, 2) }}
                                    ({{ ucfirst((string) $purchase->broker_commission_type) }} {{ number_format((float) $purchase->broker_commission_rate, 2) }})
                                </span>
                            @else
                                —
                            @endif
                        </dd>
                    </div>

                    <div>
                        <dt>Warehouse</dt>
                        <dd>{{ $purchase->warehouse?->name ?? 'Main Warehouse' }}</dd>
                    </div>

                    <div>
                        <dt>Created By</dt>
                        <dd>
                            {{ $purchase->user?->name ?? '—' }}
                            @if ($purchase->user?->role?->name || $purchase->user?->email)
                                <span class="invoice-meta-sub">{{ $purchase->user->role?->name ?? $purchase->user->email }}</span>
                            @endif
                        </dd>
                    </div>

                    @if ($purchase->due_date || $purchase->credit_days !== null)
                        <div>
                            <dt>Payment schedule</dt>
                            <dd>
                                {{ $purchase->due_date?->format('d M Y') ?? '—' }}
                                @if ($purchase->credit_days !== null)
                                    <span class="invoice-meta-sub">{{ $purchase->credit_days }} credit day{{ $purchase->credit_days === 1 ? '' : 's' }}</span>
                                @endif
                            </dd>
                        </div>
                    @endif

                    @if ($purchase->truck_no)
                        <div>
                            <dt>Truck / Gari No</dt>
                            <dd>{{ $purchase->truck_no }}</dd>
                        </div>
                    @endif

                    @if ($purchase->notes)
                        <div>
                            <dt>Notes</dt>
                            <dd>{{ $purchase->notes }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            <dl class="invoice-meta-totals" aria-label="Invoice totals">
                <div><dt>Subtotal</dt><dd>{{ number_format((float) $purchase->subtotal, 2) }}</dd></div>
                <div><dt>Discount</dt><dd>{{ number_format((float) $purchase->discount_amount, 2) }}</dd></div>
                <div><dt>Freight charges</dt><dd>{{ number_format((float) ($purchase->freight_charges ?? 0), 2) }}</dd></div>
                <div><dt>Other charges</dt><dd>{{ number_format((float) ($purchase->other_charges ?? 0), 2) }}</dd></div>
                <div class="invoice-row-grand"><dt>Grand total</dt><dd>{{ number_format((float) $purchase->grand_total, 2) }}</dd></div>
                <div><dt>Paid amount</dt><dd>{{ number_format((float) $purchase->paid_amount, 2) }}</dd></div>
                <div><dt>Due amount</dt><dd>{{ number_format((float) $purchase->due_amount, 2) }}</dd></div>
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
                        <th scope="col" class="text-right">Quantity</th>
                        <th scope="col" class="text-right">Price</th>
                        <th scope="col" class="text-right">Discount</th>
                        <th scope="col" class="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($purchase->items as $index => $item)
                        <tr>
                            <td class="text-center numeric">{{ $index + 1 }}</td>
                            <td><span class="record-name">{{ $item->product?->product_name ?? '—' }}</span></td>
                            <td><code class="record-code">{{ $item->product?->sku ?? '—' }}</code></td>
                            <td>{{ $item->unit_name ?: ($item->product?->unit?->short_name ?? '—') }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->quantity, 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->purchase_price, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->discount, 2) }}</td>
                            <td class="text-right numeric"><strong>{{ number_format((float) $item->total, 2) }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="invoice-payments-empty">No line items recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card invoice-payments-card" aria-label="Payment history">
        <div class="card-header card-header--tight">
            <div class="card-header-text">
                <h2 class="card-title">Payments ({{ $purchase->payments->count() }})</h2>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table purchase-table invoice-detail-table">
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
                            <td colspan="5" class="invoice-payments-empty">No payments recorded yet (credit purchase).</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @include('purchases.partials.cancel-modal')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/purchases.js') }}?v={{ filemtime(public_path('assets/js/purchases.js')) }}" defer></script>
@endpush
