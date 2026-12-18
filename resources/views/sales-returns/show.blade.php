@extends('layouts.admin')

@section('title', 'Sales Return '.$return->return_number.' — ProWave Technologies')
@section('page_title', 'Sales Returns')
@section('page_subtitle', 'Return voucher details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/returns.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Return {{ $return->return_number }}" subtitle="Original invoice: {{ $return->sale?->invoice_number ?? '—' }}">
        <x-slot:actions>
            <a href="{{ route('sales-returns.print', $return) }}" class="btn btn-primary" target="_blank" rel="noopener">Print voucher</a>
            @if (! $return->isCancelled())
                <a href="{{ route('sales-returns.edit', $return) }}" class="btn btn-outline">Edit</a>
                <form method="POST" action="{{ route('sales-returns.cancel', $return) }}" id="cancel-return-detail">
                    @csrf
                    <button type="button" class="btn btn-danger js-cancel-return"
                            data-form="cancel-return-detail" data-number="{{ $return->return_number }}">Cancel return</button>
                </form>
            @endif
            <a href="{{ route('sales-returns.index') }}" class="btn btn-outline">&larr; All returns</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('returns.partials.flash')

    <div class="sale-profile-grid">
        <section class="card" aria-label="Return information">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Return Information</h2>
                    <p class="card-subtitle">Voucher header and settlement.</p>
                </div>
                <div class="card-actions">
                    <span class="status-badge status-badge--{{ $return->isApproved() ? 'active' : 'inactive' }}">
                        <span class="status-badge-dot" aria-hidden="true"></span>{{ ucfirst($return->status) }}
                    </span>
                </div>
            </div>
            <div class="card-body">
                <dl class="detail-grid">
                    <div><dt>Return number</dt><dd><code class="record-code">{{ $return->return_number }}</code></dd></div>
                    <div><dt>Return date</dt><dd>{{ $return->return_date?->format('d M Y') }}</dd></div>
                    <div><dt>Customer</dt><dd>{{ $return->party?->party_name ?? '—' }} ({{ $return->party?->party_code ?? '—' }})</dd></div>
                    <div><dt>Original invoice</dt><dd><a href="{{ route('sales.show', $return->sale_id) }}" class="record-code">{{ $return->sale?->invoice_number ?? '—' }}</a></dd></div>
                    <div><dt>Reason</dt><dd>{{ $return->reason }}</dd></div>
                    <div><dt>Settlement</dt><dd>{{ $return->settlementLabel() }}</dd></div>
                    <div><dt>Refund account</dt><dd>{{ $return->account?->account_name ?? '—' }}</dd></div>
                    <div><dt>Notes</dt><dd>{{ $return->notes ?: '—' }}</dd></div>
                </dl>
            </div>
        </section>

        <section class="card" aria-label="Accounting effects">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Accounting &amp; Stock</h2>
                    <p class="card-subtitle">Effects posted once per approved version.</p>
                </div>
            </div>
            <div class="card-body">
                <dl class="total-list total-list--result">
                    <div><dt>Return amount</dt><dd>{{ number_format((float) $return->return_amount, 2) }}</dd></div>
                    <div><dt>Inventory / COGS cost</dt><dd>{{ number_format((float) $return->inventory_cost, 2) }}</dd></div>
                    <div><dt>Invoice adjustment</dt><dd>{{ number_format((float) $return->adjustment_amount, 2) }}</dd></div>
                    <div><dt>Version</dt><dd>{{ $return->version }}</dd></div>
                    <div><dt>Effects reversed</dt><dd>{{ $return->effects_reversed ? 'Yes' : 'No' }}</dd></div>
                </dl>
                <ul class="return-journal-list">
                    @if ($return->journal_entry_id)
                        <li><a href="{{ route('accounting.journals.show', $return->journal_entry_id) }}" class="record-code">Sales return journal</a></li>
                    @endif
                    @if ($return->inventory_journal_entry_id)
                        <li><a href="{{ route('accounting.journals.show', $return->inventory_journal_entry_id) }}" class="record-code">Inventory / COGS journal</a></li>
                    @endif
                    <li><a href="{{ route('ledger.show', $return->party_id) }}" class="record-code">Party ledger</a></li>
                    <li><a href="{{ route('stock.movements') }}" class="record-code">Stock ledger</a></li>
                </ul>
            </div>
        </section>
    </div>

    <section class="card sale-detail-card" aria-label="Returned products">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Returned Products</h2>
                <p class="card-subtitle">{{ $return->items->count() }} line item(s)</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table sale-table">
                <thead>
                    <tr>
                        <th>#</th><th>Product</th><th>SKU</th><th>Condition</th>
                        <th class="text-right">Qty</th><th class="text-right">Price</th>
                        <th class="text-right">Cost / unit</th><th class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($return->items as $index => $item)
                        <tr>
                            <td class="numeric">{{ $index + 1 }}</td>
                            <td><span class="record-name">{{ $item->product?->product_name ?? '—' }}</span>
                                @if ($item->note)<span class="record-subtitle">{{ $item->note }}</span>@endif</td>
                            <td><code class="record-code">{{ $item->product?->sku ?? '—' }}</code></td>
                            <td>{{ ucfirst($item->condition) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->quantity, 3) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->unit_price, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->unit_cost, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $item->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="table-empty-cell">No items recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card sale-detail-card" aria-label="Audit history">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Audit History</h2>
                <p class="card-subtitle">Append-only record of every lifecycle event.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table sale-table">
                <thead><tr><th>When</th><th>Action</th><th>User</th><th>Details</th></tr></thead>
                <tbody>
                    @forelse ($return->auditLogs as $log)
                        <tr>
                            <td class="numeric">{{ $log->created_at?->format('d M Y H:i') }}</td>
                            <td>{{ ucfirst($log->action) }}</td>
                            <td>{{ $log->user?->name ?? 'System' }}</td>
                            <td><code class="record-code">{{ $log->changes['return_number'] ?? ('v'.($log->changes['version'] ?? '—')) }}</code></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="table-empty-cell">No audit events.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @include('returns.partials.cancel-modal')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/returns.js') }}" defer></script>
@endpush
