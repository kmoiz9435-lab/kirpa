@extends('layouts.admin')

@section('title', 'Payments Dashboard — ProWave Technologies')
@section('page_title', 'Payments')
@section('page_subtitle', 'Cash and bank overview')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/payments.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Payments and Cash" subtitle="Actual cash movements from recorded receipts and payments.">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('payments.receipts.create') }}" class="btn btn-primary">Receipt Voucher</a>
                <a href="{{ route('payments.outgoing.create') }}" class="btn btn-outline">Payment Voucher</a>
                <a href="{{ route('payments.dues') }}" class="btn btn-outline">
                    Due &amp; Upcoming
                    @if (!empty($paymentReminders['total_count']))
                        <span class="badge notif-badge-urgent">{{ $paymentReminders['total_count'] }}</span>
                    @endif
                </a>
                <a href="{{ route('payments.accounts.index') }}" class="btn btn-outline">Accounts</a>
                <a href="{{ route('payments.history') }}" class="btn btn-outline">History</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('payments.partials.flash')

    <section class="payment-kpi-grid" aria-label="Payment summary">
        <x-admin.kpi-card label="Total Cash In" :value="number_format($totals['cash_in'], 2)" note="Customer receipts recorded" tone="emerald" />
        <x-admin.kpi-card label="Total Cash Out" :value="number_format($totals['cash_out'], 2)" note="Supplier payments recorded" tone="rose" />
        <x-admin.kpi-card label="Current Cash Balance" :value="number_format($totals['cash_balance'], 2)" note="Cash accounts only" tone="blue" />
        <x-admin.kpi-card label="Total Customer Receipts" :value="number_format($totals['receipts'], 2)" note="From sales payment records" tone="sky" />
        <x-admin.kpi-card label="Total Supplier Payments" :value="number_format($totals['supplier_payments'], 2)" note="From purchase payment records" tone="indigo" />
        @if ($totals['has_bank_accounts'])
            <x-admin.kpi-card label="Bank Balance" :value="number_format($totals['bank_balance'], 2)" note="Sum of bank-type accounts" tone="slate" />
        @endif
        <x-admin.kpi-card label="Today's Transactions" :value="(string) $totals['today_transactions']" note="Receipts and payments dated today" tone="amber" />
    </section>

    <section class="card payment-card" aria-label="Due and upcoming payment reminders">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Due &amp; Upcoming Payments</h2>
                <p class="card-subtitle">
                    @if (!empty($paymentReminders['total_count']))
                        {{ $paymentReminders['overdue_count'] }} overdue &middot;
                        {{ $paymentReminders['due_today_count'] }} due today &middot;
                        {{ $paymentReminders['upcoming_count'] }} upcoming (7d) &middot;
                        Payable: {{ number_format((float) $paymentReminders['payable_total'], 2) }} &middot;
                        Receivable: {{ number_format((float) $paymentReminders['receivable_total'], 2) }}
                    @else
                        No overdue or upcoming payment reminders in the next 7 days.
                    @endif
                </p>
            </div>
            <div class="card-actions">
                <a href="{{ route('payments.dues') }}" class="card-link">Full dues list</a>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table payment-table">
                <thead>
                    <tr>
                        <th scope="col">Type</th>
                        <th scope="col">Invoice</th>
                        <th scope="col">Party</th>
                        <th scope="col">Due Date</th>
                        <th scope="col" class="text-right">Due Amount</th>
                        <th scope="col">Status</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($paymentReminders['items'] ?? collect() as $rem)
                        <tr>
                            <td><span class="type-badge type-badge--{{ $rem['type'] === 'receivable' ? 'in' : 'out' }}">{{ $rem['type'] === 'payable' ? 'Payable' : 'Receivable' }}</span></td>
                            <td><a href="{{ $rem['invoice_url'] }}" class="record-code">{{ $rem['invoice_number'] }}</a></td>
                            <td>{{ $rem['party_name'] }}</td>
                            <td class="numeric">{{ $rem['due_date_label'] }}</td>
                            <td class="text-right numeric"><strong>{{ number_format((float) $rem['due_amount'], 2) }}</strong></td>
                            <td>
                                <span class="stock-badge stock-badge--{{ $rem['status'] === 'overdue' ? 'out' : ($rem['status'] === 'due_today' ? 'low' : 'in') }}">
                                    {{ $rem['badge'] }}
                                </span>
                            </td>
                            <td><a href="{{ $rem['action_url'] }}" class="btn btn-outline btn-sm">{{ $rem['action_label'] }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="table-empty-cell">No due or upcoming payment reminders right now.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card payment-card" aria-label="Account balances">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Cash &amp; Bank Accounts</h2>
                <p class="card-subtitle">Balances derived from opening balances and recorded payments.</p>
            </div>
            <div class="card-actions">
                <a href="{{ route('payments.accounts.index') }}" class="card-link">Manage accounts</a>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table payment-table">
                <thead>
                    <tr>
                        <th scope="col">Account</th>
                        <th scope="col">Type</th>
                        <th scope="col" class="text-right">Opening Balance</th>
                        <th scope="col" class="text-right">Current Balance</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($accounts as $row)
                        <tr>
                            <td><span class="record-name">{{ $row['account']->account_name }}</span></td>
                            <td>{{ ucfirst($row['account']->account_type) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $row['account']->opening_balance, 2) }}</td>
                            <td class="text-right numeric">{{ number_format($row['balance'], 2) }}</td>
                            <td><span class="status-badge status-badge--{{ $row['account']->status }}">{{ ucfirst($row['account']->status) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="table-empty-cell">No accounts configured.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card payment-card" aria-label="Recent payments">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Recent Transactions</h2>
                <p class="card-subtitle">Latest receipts and supplier payments.</p>
            </div>
            <div class="card-actions"><a href="{{ route('payments.history') }}" class="card-link">Full history</a></div>
        </div>
        <div class="table-responsive">
            <table class="data-table payment-table">
                <thead>
                    <tr>
                        <th scope="col">Number</th>
                        <th scope="col">Date</th>
                        <th scope="col">Party</th>
                        <th scope="col">Type</th>
                        <th scope="col">Method</th>
                        <th scope="col" class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recent as $row)
                        <tr>
                            <td><code class="record-code">{{ $row['number'] }}</code></td>
                            <td class="numeric">{{ $row['date'] }}</td>
                            <td>{{ $row['party'] }}</td>
                            <td><span class="type-badge type-badge--{{ $row['direction'] }}">{{ $row['type'] === 'received' ? 'Received' : 'Paid' }}</span></td>
                            <td>{{ str_replace('_', ' ', ucfirst($row['method'])) }}</td>
                            <td class="text-right numeric">{{ number_format($row['amount'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="table-empty-cell">No payments recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/payments.js') }}" defer></script>
@endpush
