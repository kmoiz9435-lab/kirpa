@extends('layouts.admin')

@section('title', 'Expenses — ProWave Technologies')
@section('page_title', 'Expenses')
@section('page_subtitle', 'Expense Management')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Expenses" subtitle="Record operating expenses; integrated with cash/bank &amp; Profit &amp; Loss.">
        <x-slot:actions>
            <a href="{{ route('expenses.categories.index') }}" class="btn btn-outline">Categories</a>
            <a href="{{ route('reports.show', 'profit-and-loss') }}" class="btn btn-outline">Profit &amp; Loss</a>
            <a href="{{ route('expenses.create') }}" class="btn btn-primary">+ Add Expense</a>
        </x-slot:actions>
    </x-admin.page-header>

    @if (session('success'))<div class="report-flash report-flash-success">{{ session('success') }}</div>@endif

    <section class="settings-section"><div class="card-body">
        <form class="filter-bar" method="GET" action="{{ route('expenses.index') }}">
            <div class="field field-search"><label class="field-label" for="search">Search</label><input type="search" id="search" name="search" class="field-input" value="{{ $search }}"></div>
            <div class="field"><label class="field-label" for="from">From</label><input type="date" id="from" name="from" class="field-input" value="{{ $from }}"></div>
            <div class="field"><label class="field-label" for="to">To</label><input type="date" id="to" name="to" class="field-input" value="{{ $to }}"></div>
            <div class="field"><label class="field-label" for="expense_category_id">Category</label><select id="expense_category_id" name="expense_category_id" class="field-input"><option value="">All</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected((string)$categoryId===(string)$c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div class="field"><label class="field-label" for="status">Status</label><select id="status" name="status" class="field-input"><option value="">All</option><option value="active" @selected($status==='active')>Active</option><option value="cancelled" @selected($status==='cancelled')>Cancelled</option></select></div>
            <div class="field"><label class="field-label" for="payment_method">Method</label><select id="payment_method" name="payment_method" class="field-input"><option value="">All</option><option value="cash" @selected($method==='cash')>Cash</option><option value="bank" @selected($method==='bank')>Bank</option></select></div>
            <button type="submit" class="btn btn-primary">Filter</button>
        </form>

        <div class="table-responsive"><table class="data-table">
            <thead><tr><th>Number</th><th>Date</th><th>Category</th><th>Title</th><th>Account</th><th>Method</th><th class="text-right">Amount</th><th>Status</th><th>Created by</th><th class="text-right">Actions</th></tr></thead>
            <tbody>
                @forelse ($expenses as $e)
                    <tr>
                        <td><a href="{{ route('expenses.show', $e) }}"><strong>{{ $e->expense_number }}</strong></a></td>
                        <td>{{ $e->expense_date?->format('Y-m-d') }}</td>
                        <td>{{ $e->category?->name ?? '—' }}</td>
                        <td>{{ $e->title }}</td>
                        <td>{{ $e->account?->account_name ?? '—' }}</td>
                        <td>{{ ucfirst($e->payment_method) }}</td>
                        <td class="text-right numeric">{{ number_format((float)$e->amount, 2) }}</td>
                        <td><span class="status-badge status-{{ $e->status }}">{{ ucfirst($e->status) }}</span></td>
                        <td>{{ $e->creator?->name ?? '—' }}</td>
                        <td class="text-right"><div class="actions-cell" style="justify-content:flex-end;">
                            <a href="{{ route('expenses.edit', $e) }}" class="btn btn-sm btn-outline">Edit</a>
                            <a href="{{ route('expenses.print', $e) }}" class="btn btn-sm btn-outline">Print</a>
                            @if(!$e->isCancelled())
                                <form method="POST" action="{{ route('expenses.cancel', $e) }}" style="display:inline;" onsubmit="return confirm('Cancel this expense?');">@csrf<button type="submit" class="btn btn-sm btn-danger">Cancel</button></form>
                            @endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="table-empty-cell">No expenses match your filters.</td></tr>
                @endforelse
            </tbody>
        </table></div>

        <p class="field-hint" style="margin-top:10px;">Page total (this page): {{ number_format($totalAmount, 2) }}</p>
        <div style="margin-top:14px;">{{ $expenses->links() }}</div>
    </div></section>
@endsection
