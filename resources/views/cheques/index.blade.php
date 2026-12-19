@extends('layouts.admin')

@section('title', 'Cheque Management — ProWave Technologies')
@section('page_title', 'Cheques')
@section('page_subtitle', 'Received & issued cheques tracking')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/payments.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Cheque Management" subtitle="Track received customer cheques and issued supplier cheques from pending to cleared or bounced.">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('cheques.create') }}" class="btn btn-primary">+ Add Cheque</a>
                <a href="{{ route('payments.dashboard') }}" class="btn btn-outline">Payments</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('payments.partials.flash')

    <section class="payment-kpi-grid" aria-label="Cheque summary">
        <x-admin.kpi-card label="Pending Received" :value="number_format($totals['pending_received'], 2)" note="From customers (pending/deposited)" tone="emerald" />
        <x-admin.kpi-card label="Pending Issued" :value="number_format($totals['pending_issued'], 2)" note="To suppliers (pending/deposited)" tone="amber" />
        <x-admin.kpi-card label="Cleared Total" :value="number_format($totals['cleared_total'], 2)" note="Cleared cheques" tone="blue" />
        <x-admin.kpi-card label="Bounced Cheques" :value="(string) $totals['bounced_count']" note="Requires follow-up" tone="rose" />
    </section>

    <section class="card payment-card" aria-label="Cheques list">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Cheques</h2>
                <p class="card-subtitle">{{ $cheques->total() }} cheque(s)</p>
            </div>
        </div>

        <form method="GET" action="{{ route('cheques.index') }}" class="payment-filters" role="search">
            <div class="filter-field filter-field--search">
                <input type="search" name="search" class="filter-input filter-input--search" value="{{ $search }}" placeholder="Cheque #, bank, or party" autocomplete="off">
            </div>
            <div class="filter-field">
                <select name="type" class="filter-input js-auto-submit">
                    <option value="">All types</option>
                    <option value="received" @selected($type === 'received')>Received (Customer)</option>
                    <option value="issued" @selected($type === 'issued')>Issued (Supplier)</option>
                </select>
            </div>
            <div class="filter-field">
                <select name="status" class="filter-input js-auto-submit">
                    <option value="">All statuses</option>
                    <option value="pending" @selected($status === 'pending')>Pending</option>
                    <option value="deposited" @selected($status === 'deposited')>Deposited</option>
                    <option value="cleared" @selected($status === 'cleared')>Cleared</option>
                    <option value="bounced" @selected($status === 'bounced')>Bounced</option>
                    <option value="cancelled" @selected($status === 'cancelled')>Cancelled</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                @if ($search !== '' || $type || $status)
                    <a href="{{ route('cheques.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table payment-table">
                <thead>
                    <tr>
                        <th scope="col">Cheque #</th>
                        <th scope="col">Type</th>
                        <th scope="col">Party</th>
                        <th scope="col">Bank / Account</th>
                        <th scope="col">Cheque Date</th>
                        <th scope="col" class="text-right">Amount</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($cheques as $cheque)
                        <tr>
                            <td><code class="record-code">{{ $cheque->cheque_number }}</code></td>
                            <td>
                                <span class="type-badge type-badge--{{ $cheque->cheque_type === 'received' ? 'in' : 'out' }}">
                                    {{ ucfirst($cheque->cheque_type) }}
                                </span>
                            </td>
                            <td>{{ $cheque->party?->party_name ?? '—' }}</td>
                            <td>
                                <span>{{ $cheque->bank_name ?: ($cheque->cashAccount?->account_name ?? '—') }}</span>
                                @if ($cheque->bounced_reason && $cheque->status === 'bounced')
                                    <span class="record-subtitle" style="color:#b91c1c;">{{ $cheque->bounced_reason }}</span>
                                @endif
                            </td>
                            <td class="numeric">
                                {{ $cheque->cheque_date->format('d M Y') }}
                                @if ($cheque->isDueOrOverdue())
                                    <span class="stock-badge stock-badge--out">Due</span>
                                @endif
                            </td>
                            <td class="text-right numeric"><strong>{{ number_format((float) $cheque->amount, 2) }}</strong></td>
                            <td>
                                <span class="status-badge status-badge--{{ $cheque->status === 'cleared' ? 'active' : (in_array($cheque->status, ['bounced', 'cancelled']) ? 'inactive' : 'pending') }}">
                                    {{ ucfirst($cheque->status) }}
                                </span>
                            </td>
                            <td class="col-actions">
                                <div class="row-actions">
                                    @if ($cheque->status === 'pending')
                                        <form method="POST" action="{{ route('cheques.status', $cheque) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="deposited">
                                            <button type="submit" class="btn btn-sm btn-outline">Deposit</button>
                                        </form>
                                    @endif
                                    @if (in_array($cheque->status, ['pending', 'deposited']))
                                        <form method="POST" action="{{ route('cheques.status', $cheque) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="cleared">
                                            <button type="submit" class="btn btn-sm btn-primary">Clear</button>
                                        </form>
                                        <form method="POST" action="{{ route('cheques.status', $cheque) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="bounced">
                                            <button type="submit" class="btn btn-sm btn-danger">Bounce</button>
                                        </form>
                                    @endif
                                    @if ($cheque->status === 'cleared')
                                        <a href="{{ route($cheque->cheque_type === 'received' ? 'payments.receipts.create' : 'payments.outgoing.create', ['party_id' => $cheque->party_id, 'amount' => number_format((float) $cheque->amount, 2, '.', '')]) }}" class="btn btn-sm btn-outline">Record Payment</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="table-empty-cell">No cheques recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('payments.partials.pagination', ['paginator' => $cheques])
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/payments.js') }}" defer></script>
@endpush
