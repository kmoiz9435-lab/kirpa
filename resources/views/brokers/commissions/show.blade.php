@extends('layouts.admin')

@section('title', 'Commission Details — ProWave Technologies')
@section('page_title', 'Brokers')
@section('page_subtitle', 'Commission record')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/brokers.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Commission {{ $commission->commission_number }}" subtitle="Broker: {{ $commission->broker?->broker_name ?? '—' }}">
        <x-slot:actions>
            @if ($commission->source_type === 'manual' && $commission->isConfirmed() && (float) $commission->paid_amount <= 0)
                <form method="POST" action="{{ route('brokers.commissions.cancel', $commission) }}">
                    @csrf
                    <button type="submit" class="btn btn-danger">Cancel commission</button>
                </form>
            @endif
            @if ($commission->isConfirmed() && (float) $commission->due_amount > 0)
                <a href="{{ route('brokers.payments.create', ['broker_id' => $commission->broker_id]) }}" class="btn btn-primary">Pay Broker</a>
            @endif
            <a href="{{ route('brokers.commissions.index') }}" class="btn btn-outline">&larr; Back to commissions</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('brokers.partials.flash')

    <div class="party-profile-grid">
        <section class="card" aria-label="Commission details">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Commission Details</h2>
                    <p class="card-subtitle">Source deal &amp; calculation breakdown.</p>
                </div>
                <div class="card-actions">
                    <span class="status-badge status-badge--{{ $commission->isConfirmed() ? 'active' : 'inactive' }}">{{ ucfirst($commission->status) }}</span>
                </div>
            </div>
            <div class="card-body">
                <dl class="detail-grid">
                    <div><dt>Commission #</dt><dd><code class="record-code">{{ $commission->commission_number }}</code></dd></div>
                    <div><dt>Date</dt><dd>{{ $commission->commission_date?->format('d M Y') }}</dd></div>
                    <div><dt>Broker</dt><dd><a href="{{ route('brokers.show', $commission->broker) }}">{{ $commission->broker?->broker_name ?? '—' }}</a></dd></div>
                    <div><dt>Source</dt><dd>{{ $commission->sourceLabel() }} ({{ $commission->sourceInvoiceNumber() }})</dd></div>
                    <div><dt>Party</dt><dd>{{ $commission->party?->party_name ?? '—' }}</dd></div>
                    <div><dt>Rule</dt><dd>{{ ucfirst(str_replace('_', ' ', $commission->commission_type)) }} · {{ number_format((float) $commission->commission_rate, 2) }}</dd></div>
                    <div><dt>Deal Amount</dt><dd>{{ number_format((float) $commission->deal_amount, 2) }}</dd></div>
                    <div><dt>Deal Quantity</dt><dd>{{ number_format((float) $commission->deal_quantity, 3) }}</dd></div>
                    <div><dt>Notes</dt><dd>{{ $commission->notes ?: '—' }}</dd></div>
                </dl>
            </div>
        </section>

        <section class="card" aria-label="Settlement summary">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Settlement Summary</h2>
                    <p class="card-subtitle">Current payable balance on this commission.</p>
                </div>
            </div>
            <div class="card-body">
                <dl class="total-list">
                    <div><dt>Commission Amount</dt><dd>{{ number_format((float) $commission->commission_amount, 2) }}</dd></div>
                    <div><dt>Paid Amount</dt><dd>{{ number_format((float) $commission->paid_amount, 2) }}</dd></div>
                    <div class="total-grand"><dt>Due Amount</dt><dd>{{ number_format((float) $commission->due_amount, 2) }}</dd></div>
                    <div><dt>Payment Status</dt><dd><span class="pay-badge pay-badge--{{ $commission->payment_status }}">{{ ucfirst($commission->payment_status) }}</span></dd></div>
                    @if ($commission->journalEntry)
                        <div><dt>Journal Entry</dt><dd><a href="{{ route('accounting.journals.show', $commission->journalEntry) }}" class="record-code">{{ $commission->journalEntry->entry_number }}</a></dd></div>
                    @endif
                </dl>
            </div>
        </section>
    </div>

    <section class="card party-history-card" aria-label="Payment allocations">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Payment Allocations</h2>
                <p class="card-subtitle">Payout vouchers applied to this commission.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table party-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Voucher #</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-right">Allocated Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($commission->allocations as $alloc)
                        <tr>
                            <td class="numeric">{{ $alloc->payment?->payment_date?->format('d M Y') ?? '—' }}</td>
                            <td>
                                @if ($alloc->payment)
                                    <a href="{{ route('brokers.payments.show', $alloc->payment) }}" class="record-code">{{ $alloc->payment->transaction_number }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ ucfirst($alloc->payment?->status ?? '—') }}</td>
                            <td class="text-right numeric">{{ number_format((float) $alloc->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="table-empty-cell"><x-admin.empty-state title="No payments allocated" description="Payments allocated to this commission will appear here." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/brokers.js') }}" defer></script>
@endpush
