@extends('layouts.admin')

@section('title', 'Sale Invoice — ProWave Technologies')
@section('page_title', 'Sales')
@section('page_subtitle', 'Sale invoice')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}?v={{ filemtime(public_path('assets/css/sales.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/invoice-sheet.css') }}?v={{ filemtime(public_path('assets/css/invoice-sheet.css')) }}">
@endpush

@section('content')
    <div class="invoice-compact-header">
        <x-admin.page-header title="Sale {{ $sale->invoice_number }}">
            <x-slot:actions>
                @if (! $sale->isCancelled() && (float) $sale->due_amount > 0)
                    <a href="{{ route('payments.receipts.create', ['party_id' => $sale->party_id, 'amount' => number_format((float) $sale->due_amount, 2, '.', '')]) }}"
                       class="btn btn-primary btn-sm">Receive payment</a>
                @endif
                <a href="{{ route('sales.print', $sale) }}" class="btn btn-outline btn-sm" target="_blank" rel="noopener">Print invoice</a>
                @if (! $sale->isCancelled())
                    <a href="{{ route('sales.edit', $sale) }}" class="btn btn-outline btn-sm">Edit</a>
                    <form method="POST" action="{{ route('sales.cancel', $sale) }}" id="cancel-sale-detail">
                        @csrf
                        <button type="button" class="btn btn-danger btn-sm js-cancel-sale"
                                data-form="cancel-sale-detail"
                                data-invoice="{{ $sale->invoice_number }}">Cancel</button>
                    </form>
                @endif
                <a href="{{ route('sales.index') }}" class="btn btn-outline btn-sm">&larr; Back</a>
            </x-slot:actions>
        </x-admin.page-header>
    </div>

    @include('sales.partials.flash')

    @php $dueState = \App\Services\PaymentReminderService::describeDueState($sale); @endphp

    <section class="card invoice-sheet-card" aria-label="Sale invoice">
        <div class="invoice-meta-split">
            <div>
                <div class="invoice-meta-head">
                    <code class="record-code invoice-meta-number">{{ $sale->invoice_number }}</code>
                    <span class="invoice-meta-date">{{ $sale->sale_date?->format('d M Y') }}</span>
                    <span class="pay-badge pay-badge--{{ $sale->payment_status }}">{{ ucfirst($sale->payment_status) }}</span>
                    <span class="status-badge status-badge--{{ $sale->isCancelled() ? 'inactive' : 'active' }}">
                        <span class="status-badge-dot" aria-hidden="true"></span>
                        {{ ucfirst($sale->status) }}
                    </span>
                    @if ($dueState)
                        <span class="due-pill due-pill--{{ $dueState['status'] }}">{{ $dueState['badge'] }}</span>
                    @endif
                    @if ($sale->is_pending_soda)
                        <span class="due-pill due-pill--overdue">Pending Soda</span>
                    @endif
                </div>

                <dl class="invoice-meta-grid">
                    <div>
                        <dt>Customer</dt>
                        <dd>
                            {{ $sale->party?->party_name ?? '—' }}
                            <span class="invoice-meta-sub">
                                {{ $sale->party?->party_code ?? '—' }}
                                @if ($sale->party?->mobile) &middot; {{ $sale->party->mobile }} @endif
                            </span>
                        </dd>
                    </div>

                    <div>
                        <dt>Broker</dt>
                        <dd>
                            @if ($sale->broker)
                                <a href="{{ route('brokers.show', $sale->broker) }}" class="record-code">{{ $sale->broker->broker_name }}</a>
                                <span class="invoice-meta-sub">
                                    Commission: {{ number_format((float) $sale->broker_commission_amount, 2) }}
                                    ({{ ucfirst((string) $sale->broker_commission_type) }} {{ number_format((float) $sale->broker_commission_rate, 2) }})
                                </span>
                            @else
                                —
                            @endif
                        </dd>
                    </div>

                    <div>
                        <dt>Warehouse</dt>
                        <dd>{{ $sale->warehouse?->name ?? 'Main Warehouse' }}</dd>
                    </div>

                    <div>
                        <dt>Created By</dt>
                        <dd>
                            {{ $sale->user?->name ?? '—' }}
                            @if ($sale->user?->role?->name || $sale->user?->email)
                                <span class="invoice-meta-sub">{{ $sale->user->role?->name ?? $sale->user->email }}</span>
                            @endif
                        </dd>
                    </div>

                    @if ($sale->due_date || $sale->credit_days !== null)
                        <div>
                            <dt>Payment schedule</dt>
                            <dd>
                                {{ $sale->due_date?->format('d M Y') ?? '—' }}
                                @if ($sale->credit_days !== null)
                                    <span class="invoice-meta-sub">{{ $sale->credit_days }} credit day{{ $sale->credit_days === 1 ? '' : 's' }}</span>
                                @endif
                            </dd>
                        </div>
                    @endif

                    @if ($sale->truck_no)
                        <div>
                            <dt>Truck / Gari No</dt>
                            <dd>{{ $sale->truck_no }}</dd>
                        </div>
                    @endif

                    @if ($sale->gari_name)
                        <div>
                            <dt>Vehicle Name</dt>
                            <dd>{{ $sale->gari_name }}</dd>
                        </div>
                    @endif

                    @if ($sale->notes)
                        <div>
                            <dt>Notes</dt>
                            <dd>{{ $sale->notes }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            <dl class="invoice-meta-totals" aria-label="Invoice totals">
                <div><dt>Subtotal</dt><dd>{{ number_format((float) $sale->subtotal, 2) }}</dd></div>
                <div><dt>Discount</dt><dd>{{ number_format((float) $sale->discount_amount, 2) }}</dd></div>
                <div><dt>Freight charges</dt><dd>{{ number_format((float) ($sale->freight_charges ?? 0), 2) }}</dd></div>
                <div><dt>Other charges</dt><dd>{{ number_format((float) ($sale->other_charges ?? 0), 2) }}</dd></div>
                @if ((float) ($sale->packing_amount ?? 0) > 0)
                    <div><dt>Packing amount</dt><dd>{{ number_format((float) $sale->packing_amount, 2) }}</dd></div>
                @endif
                <div class="invoice-row-grand"><dt>Grand total</dt><dd>{{ number_format((float) $sale->grand_total, 2) }}</dd></div>
                <div><dt>Paid amount</dt><dd>{{ number_format((float) $sale->paid_amount, 2) }}</dd></div>
                <div><dt>Due amount</dt><dd>{{ number_format((float) $sale->due_amount, 2) }}</dd></div>
            </dl>
        </div>

        <div class="table-responsive">
            <table class="data-table sale-table invoice-detail-table">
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
                    @forelse ($sale->items as $index => $item)
                        <tr>
                            <td class="text-center numeric">{{ $index + 1 }}</td>
                            <td><span class="record-name">{{ $item->product?->product_name ?? '—' }}</span></td>
                            <td><code class="record-code">{{ $item->product?->sku ?? '—' }}</code></td>
                            <td>{{ $item->unit_name ?: ($item->product?->unit?->short_name ?? '—') }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->quantity, 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->sale_price, 2) }}</td>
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
                <h2 class="card-title">Payments ({{ $sale->payments->count() }})</h2>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table sale-table invoice-detail-table">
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
                            <td colspan="5" class="invoice-payments-empty">No payments recorded yet (credit sale).</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @include('sales.partials.cancel-modal')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/sales.js') }}?v={{ filemtime(public_path('assets/js/sales.js')) }}" defer></script>
@endpush
