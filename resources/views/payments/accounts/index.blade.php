@extends('layouts.admin')

@section('title', 'Cash & Bank Accounts — ProWave Technologies')
@section('page_title', 'Payments')
@section('page_subtitle', 'Cash and bank accounts')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/payments.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Cash and Bank Accounts" subtitle="Manage the accounts used by receipts and supplier payments.">
        <x-slot:actions>
            <a href="{{ route('payments.accounts.create') }}" class="btn btn-primary">Add Account</a>
            <a href="{{ route('accounting.dashboard') }}" class="btn btn-outline">Dashboard</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('payments.partials.flash')

    <section class="card payment-card" aria-label="Account list">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Accounts</h2>
                <p class="card-subtitle">{{ $accounts->count() }} account(s)</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table payment-table">
                <thead>
                    <tr>
                        <th scope="col">Account Name</th>
                        <th scope="col">Type</th>
                        <th scope="col">Account Number</th>
                        <th scope="col">Bank Name</th>
                        <th scope="col" class="text-right">Opening Balance</th>
                        <th scope="col" class="text-right">Current Balance</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($accounts as $row)
                        @php $account = $row['account']; @endphp
                        <tr>
                            <td><span class="record-name">{{ $account->account_name }}</span></td>
                            <td>{{ ucfirst($account->account_type) }}</td>
                            <td>{{ $account->account_number ?: '—' }}</td>
                            <td>{{ $account->bank_name ?: '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $account->opening_balance, 2) }}</td>
                            <td class="text-right numeric">{{ number_format($row['balance'], 2) }}</td>
                            <td><span class="status-badge status-badge--{{ $account->status }}">{{ ucfirst($account->status) }}</span></td>
                            <td>
                                <div class="row-actions" style="display:inline-flex; align-items:center; gap:6px; flex-wrap:nowrap;">
                                    <a href="{{ route('payments.accounts.ledger', $account) }}" class="btn btn-sm btn-outline" title="Ledger" aria-label="Ledger" style="padding:6px 8px;">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                                    </a>
                                    <a href="{{ route('payments.accounts.edit', $account) }}" class="btn btn-sm btn-outline" title="Edit" aria-label="Edit" style="padding:6px 8px;">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                    </a>
                                    <form method="POST" action="{{ route('payments.accounts.toggle', $account) }}" style="margin:0;">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-sm btn-outline"
                                                title="{{ $account->status === 'active' ? 'Deactivate' : 'Activate' }}"
                                                aria-label="{{ $account->status === 'active' ? 'Deactivate' : 'Activate' }}"
                                                style="padding:6px 8px; color:{{ $account->status === 'active' ? '#b45309' : '#15803d' }};">
                                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/></svg>
                                        </button>
                                    </form>
                                    <form id="delete-account-{{ $account->id }}" method="POST" action="{{ route('payments.accounts.destroy', $account) }}" style="margin:0;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="button" class="btn btn-sm btn-danger js-delete-account"
                                                data-form="delete-account-{{ $account->id }}"
                                                data-name="{{ $account->account_name }}"
                                                title="Delete" aria-label="Delete" style="padding:6px 8px;">
                                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="table-empty-cell">No accounts configured.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="modal-backdrop js-delete-modal" hidden>
        <div class="confirm-modal" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle">
            <div class="confirm-modal-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                    <line x1="12" y1="9" x2="12" y2="13" />
                    <line x1="12" y1="17" x2="12.01" y2="17" />
                </svg>
            </div>
            <h2 class="confirm-modal-title" id="deleteModalTitle">Delete account?</h2>
            <p class="confirm-modal-text"><strong class="js-delete-name"></strong> will be removed if no payments are linked to it.</p>
            <div class="confirm-modal-actions">
                <button type="button" class="btn btn-outline js-cancel-delete">Cancel</button>
                <button type="button" class="btn btn-danger js-confirm-delete">Delete account</button>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/payments.js') }}" defer></script>
@endpush
