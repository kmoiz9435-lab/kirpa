@extends('layouts.admin')

@section('title', 'Chart of Accounts — TradeAxis BMS')
@section('page_title', 'Accounting')
@section('page_subtitle', 'Chart of accounts')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Chart of Accounts" subtitle="Basic accounts used for manual double-entry journals.">
        <x-slot:actions>
            <a href="{{ route('accounting.dashboard') }}" class="btn btn-outline">Overview</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card ledger-card" aria-label="Chart of accounts">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Accounts</h2>
                <p class="card-subtitle">{{ $accounts->count() }} default account(s)</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table ledger-table">
                <thead>
                    <tr><th>Code</th><th>Account Name</th><th>Type</th><th>Status</th><th class="text-right">Journal Balance</th></tr>
                </thead>
                <tbody>
                    @forelse ($accounts as $row)
                        <tr>
                            <td><code class="record-code">{{ $row['account']->code }}</code></td>
                            <td><span class="record-name">{{ $row['account']->name }}</span></td>
                            <td>{{ ucfirst($row['account']->account_type) }}</td>
                            <td><span class="status-badge status-badge--{{ $row['account']->status }}">{{ ucfirst($row['account']->status) }}</span></td>
                            <td class="text-right numeric">{{ number_format($row['balance'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="table-empty-cell">No accounts configured.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
