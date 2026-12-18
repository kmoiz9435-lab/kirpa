@extends('layouts.admin')

@section('title', 'Expense '.$expense->expense_number.' — ProWave Technologies')
@section('page_title', 'Expenses')
@section('page_subtitle', 'Expense Detail')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@section('content')
    <x-admin.page-header :title="'Expense '.$expense->expense_number" :subtitle="$expense->title">
        <x-slot:actions>
            <a href="{{ route('expenses.index') }}" class="btn btn-outline">Back</a>
            <a href="{{ route('expenses.print', $expense) }}" class="btn btn-outline">Print Voucher</a>
            @if(!$expense->isCancelled())<a href="{{ route('expenses.edit', $expense) }}" class="btn btn-outline">Edit</a>@endif
        </x-slot:actions>
    </x-admin.page-header>

    @if (session('success'))<div class="report-flash report-flash-success">{{ session('success') }}</div>@endif

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
        <section class="settings-section"><div class="card-body">
            <h2 class="card-title" style="margin-bottom:12px;">Details</h2>
            <table class="data-table"><tbody>
                <tr><td>Number</td><td><strong>{{ $expense->expense_number }}</strong></td></tr>
                <tr><td>Date</td><td>{{ $expense->expense_date?->format('Y-m-d') }}</td></tr>
                <tr><td>Category</td><td>{{ $expense->category?->name ?? '—' }}</td></tr>
                <tr><td>Title</td><td>{{ $expense->title }}</td></tr>
                <tr><td>Amount</td><td class="numeric"><strong>{{ number_format((float)$expense->amount,2) }}</strong></td></tr>
                <tr><td>Method</td><td>{{ ucfirst($expense->payment_method) }}</td></tr>
                <tr><td>Account</td><td>{{ $expense->account?->account_name ?? '—' }}</td></tr>
                <tr><td>Reference</td><td>{{ $expense->reference_number ?? '—' }}</td></tr>
                <tr><td>Status</td><td><span class="status-badge status-{{ $expense->status }}">{{ ucfirst($expense->status) }}</span></td></tr>
                <tr><td>Created by</td><td>{{ $expense->creator?->name ?? '—' }}</td></tr>
            </tbody></table>
            @if($expense->description)<p class="field-hint" style="margin-top:10px;">{{ $expense->description }}</p>@endif
            @if($expense->journal_entry_id)<p class="field-hint">Accounting journal: #{{ $expense->journal_entry_id }}</p>@endif
        </div></section>

        <section class="settings-section"><div class="card-body">
            <h2 class="card-title" style="margin-bottom:12px;">Expense history / audit log</h2>
            <div class="table-responsive"><table class="data-table"><tbody>
                @forelse($expense->auditLogs as $log)
                    <tr><td>{{ ucfirst($log->action) }}</td><td>{{ $log->user?->name ?? '—' }}</td><td>{{ $log->created_at?->format('Y-m-d H:i') }}</td></tr>
                @empty <tr><td class="table-empty-cell">No history.</td></tr> @endforelse
            </tbody></table></div>
        </div></section>
    </div>

    @if(!$expense->isCancelled())
        <form method="POST" action="{{ route('expenses.cancel', $expense) }}" style="margin-top:16px;" onsubmit="return confirm('Cancel this expense? Accounting effects will be reversed.');">@csrf
            <button type="submit" class="btn btn-danger">Cancel Expense</button>
        </form>
    @endif
@endsection
