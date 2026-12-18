@extends('layouts.admin')

@section('title', 'Chart of Accounts — ProWave Technologies')
@section('page_title', 'Accounting')
@section('page_subtitle', 'Chart of accounts')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting.css') }}?v={{ filemtime(public_path('assets/css/accounting.css')) }}">
@endpush

@section('content')
    <x-admin.page-header title="Chart of Accounts" subtitle="Manage ledger accounts, banks, cash books and opening balances.">
        <x-slot:actions>
            <a href="{{ route('payments.accounts.index') }}" class="btn btn-outline">Cash &amp; Bank Accounts</a>
            <a href="{{ route('accounting.dashboard') }}" class="btn btn-outline">Overview</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('ledger.partials.flash')

    <section class="card ledger-card" aria-label="Add chart account" style="margin-bottom: 18px;">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Add Account</h2>
                <p class="card-subtitle">Bank &amp; Cash accounts also sync with Payments so you can receive/pay directly from them.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('accounting.chart.store') }}">
                @csrf
                <div class="form-grid" style="display:grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px;">
                    <div class="form-field">
                        <label for="code" class="form-label">Code <span class="required">*</span></label>
                        <input type="text" id="code" name="code" class="form-control @error('code') is-invalid @enderror"
                               value="{{ old('code', $suggestedCode ?? '1110') }}" maxlength="20" required>
                        @error('code') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="name" class="form-label">Account Name <span class="required">*</span></label>
                        <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror"
                               value="{{ old('name') }}" placeholder="e.g. Meezan Bank" maxlength="120" required>
                        @error('name') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="account_category" class="form-label">Account Type <span class="required">*</span></label>
                        <select id="account_category" name="account_category" class="form-control @error('account_category') is-invalid @enderror" required>
                            <option value="bank" @selected(old('account_category', 'bank') === 'bank')>Bank (Asset)</option>
                            <option value="cash" @selected(old('account_category') === 'cash')>Cash (Asset)</option>
                            <option value="asset" @selected(old('account_category') === 'asset')>Other Asset</option>
                            <option value="liability" @selected(old('account_category') === 'liability')>Liability</option>
                            <option value="equity" @selected(old('account_category') === 'equity')>Equity</option>
                            <option value="income" @selected(old('account_category') === 'income')>Income</option>
                            <option value="expense" @selected(old('account_category') === 'expense')>Expense</option>
                        </select>
                        @error('account_category') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="opening_balance" class="form-label">Opening Balance</label>
                        <input type="number" id="opening_balance" name="opening_balance" class="form-control @error('opening_balance') is-invalid @enderror"
                               value="{{ old('opening_balance', 0) }}" step="0.01" min="0" inputmode="decimal">
                        @error('opening_balance') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="form-grid" style="display:grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-top: 10px; align-items: end;">
                    <div class="form-field">
                        <label for="bank_name" class="form-label">Bank Name (Optional)</label>
                        <input type="text" id="bank_name" name="bank_name" class="form-control @error('bank_name') is-invalid @enderror"
                               value="{{ old('bank_name') }}" placeholder="e.g. Meezan Bank Ltd" maxlength="120">
                    </div>

                    <div class="form-field">
                        <label for="account_number" class="form-label">Account / IBAN (Optional)</label>
                        <input type="text" id="account_number" name="account_number" class="form-control @error('account_number') is-invalid @enderror"
                               value="{{ old('account_number') }}" placeholder="Account number" maxlength="80">
                    </div>

                    <div class="form-field" style="justify-self: end;">
                        <button type="submit" class="btn btn-primary">Add Account</button>
                    </div>
                </div>
            </form>
        </div>
    </section>

    <section class="card ledger-card" aria-label="Chart of accounts">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Accounts</h2>
                <p class="card-subtitle">{{ $accounts->count() }} account(s)</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table ledger-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Account Name</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th class="text-right">Journal Balance</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($accounts as $row)
                        <tr>
                            <td><code class="record-code">{{ $row['account']->code }}</code></td>
                            <td><span class="record-name">{{ $row['account']->name }}</span></td>
                            <td>{{ ucfirst($row['account']->account_type) }}</td>
                            <td><span class="status-badge status-badge--{{ $row['account']->status }}">{{ ucfirst($row['account']->status) }}</span></td>
                            <td class="text-right numeric">{{ number_format($row['balance'], 2) }}</td>
                            <td class="text-right" style="white-space:nowrap;">
                                <button type="button" class="btn btn-outline btn-sm"
                                        onclick="var el = document.getElementById('edit-account-{{ $row['account']->id }}'); el.style.display = el.style.display === 'none' ? 'table-row' : 'none';">
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('accounting.chart.toggle', $row['account']) }}" style="display:inline;">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-outline btn-sm">
                                        {{ $row['account']->status === 'active' ? 'Deactivate' : 'Activate' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <tr id="edit-account-{{ $row['account']->id }}" style="display:none; background:#f8fafc;">
                            <td colspan="6">
                                <form method="POST" action="{{ route('accounting.chart.update', $row['account']) }}" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
                                    @csrf
                                    @method('PATCH')
                                    <input type="text" name="code" class="form-control" value="{{ $row['account']->code }}" required maxlength="32" style="width:110px;" aria-label="Account code">
                                    <input type="text" name="name" class="form-control" value="{{ $row['account']->name }}" required maxlength="120" style="flex:1; min-width:180px;" aria-label="Account name">
                                    <select name="account_type" class="form-control" style="width:130px;" aria-label="Account type">
                                        @foreach (['asset' => 'Asset', 'liability' => 'Liability', 'equity' => 'Equity', 'income' => 'Income', 'expense' => 'Expense'] as $typeVal => $typeLabel)
                                            <option value="{{ $typeVal }}" @selected($row['account']->account_type === $typeVal)>{{ $typeLabel }}</option>
                                        @endforeach
                                    </select>
                                    <select name="status" class="form-control" style="width:115px;" aria-label="Status">
                                        <option value="active" @selected($row['account']->status === 'active')>Active</option>
                                        <option value="inactive" @selected($row['account']->status === 'inactive')>Inactive</option>
                                    </select>
                                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                    <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('edit-account-{{ $row['account']->id }}').style.display='none';">Cancel</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="table-empty-cell">No accounts configured.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
