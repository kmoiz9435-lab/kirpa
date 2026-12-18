@extends('layouts.admin')

@section('title', 'Payout Voucher — ProWave Technologies')
@section('page_title', 'Brokers')
@section('page_subtitle', 'Commission payout details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/brokers.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Voucher {{ $payment->transaction_number }}" subtitle="Broker: {{ $payment->broker?->broker_name ?? '—' }}">
        <x-slot:actions>
            <a href="{{ route('brokers.payments.print', $payment) }}" class="btn btn-primary" target="_blank" rel="noopener">Print Voucher</a>
            @if ($payment->isCompleted())
                <form method="POST" action="{{ route('brokers.payments.cancel', $payment) }}">
                    @csrf
                    <button type="submit" class="btn btn-danger">Cancel Payout</button>
                </form>
            @endif
            <a href="{{ route('brokers.payments.index') }}" class="btn btn-outline">&larr; Back to payouts</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('brokers.partials.flash')

    <div class="party-profile-grid">
        <section class="card" aria-label="Payout details">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Payout Information</h2>
                    <p class="card-subtitle">Cash/Bank disbursement details.</p>
                </div>
                <div class="card-actions">
                    <span class="status-badge status-badge--{{ $payment->isCompleted() ? 'active' : 'inactive' }}">{{ ucfirst($payment->status) }}</span>
                </div>
            </div>
            <div class="card-body">
                <dl class="detail-grid">
                    <div><dt>Voucher #</dt><dd><code class="record-code">{{ $payment->transaction_number }}</code></dd></div>
                    <div><dt>Payment Date</dt><dd>{{ $payment->payment_date?->format('d M Y') }}</dd></div>
                    <div><dt>Broker</dt><dd><a href="{{ route('brokers.show', $payment->broker) }}">{{ $payment->broker?->broker_name ?? '—' }}</a></dd></div>
                    <div><dt>Account</dt><dd>{{ $payment->account?->account_name ?? '—' }}</dd></div>
                    <div><dt>Method</dt><dd>{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</dd></div>
                    <div><dt>Reference</dt><dd>{{ $payment->reference ?: '—' }}</dd></div>
                    <div><dt>Amount Paid</dt><dd><strong>{{ number_format((float) $payment->amount, 2) }}</strong></dd></div>
                    <div><dt>Notes</dt><dd>{{ $payment->notes ?: '—' }}</dd></div>
                </dl>
            </div>
        </section>

        <section class="card" aria-label="Accounting entry">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Accounting Posting</h2>
                    <p class="card-subtitle">Double-entry journal posted via JournalService.</p>
                </div>
            </div>
            <div class="card-body">
                @if ($payment->journalEntry)
                    <dl class="total-list">
                        <div><dt>Journal Entry</dt><dd><a href="{{ route('accounting.journals.show', $payment->journalEntry) }}" class="record-code">{{ $payment->journalEntry->entry_number }}</a></dd></div>
                        @foreach ($payment->journalEntry->lines as $line)
                            <div>
                                <dt>{{ $line->account?->code }} {{ $line->account?->name }}</dt>
                                <dd>{{ (float) $line->debit > 0 ? 'Dr '.number_format((float) $line->debit, 2) : 'Cr '.number_format((float) $line->credit, 2) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @else
                    <p class="form-help">No journal entry linked.</p>
                @endif
            </div>
        </section>
    </div>

    <section class="card party-history-card" aria-label="Allocated commissions">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Allocations</h2>
                <p class="card-subtitle">Commissions and opening balance settled by this voucher.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table party-table">
                <thead>
                    <tr>
                        <th scope="col">Type</th>
                        <th scope="col">Commission #</th>
                        <th scope="col">Source Invoice</th>
                        <th scope="col" class="text-right">Allocated Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($payment->allocations as $alloc)
                        <tr>
                            <td>{{ ucfirst($alloc->allocation_type) }}</td>
                            <td>
                                @if ($alloc->commission)
                                    <a href="{{ route('brokers.commissions.show', $alloc->commission) }}" class="record-code">{{ $alloc->commission->commission_number }}</a>
                                @else
                                    Opening Payable
                                @endif
                            </td>
                            <td>{{ $alloc->commission?->sourceInvoiceNumber() ?? '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $alloc->amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/brokers.js') }}" defer></script>
@endpush
