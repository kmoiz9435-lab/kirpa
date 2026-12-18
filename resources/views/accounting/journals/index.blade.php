@extends('layouts.admin')

@section('title', 'Journals — ProWave Technologies')
@section('page_title', 'Accounting')
@section('page_subtitle', 'Journal entries')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Journal Entries" subtitle="Balanced double-entry postings only.">
        <x-slot:actions>
            <a href="{{ route('accounting.journals.create') }}" class="btn btn-primary">New Journal</a>
            <a href="{{ route('accounting.general-ledger') }}" class="btn btn-outline">General Ledger</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('ledger.partials.flash')

    <section class="card ledger-card" aria-label="Journal list">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Journals</h2>
                <p class="card-subtitle">Debits {{ number_format($totals['debit'], 2) }} · Credits {{ number_format($totals['credit'], 2) }}</p>
            </div>
            <div class="card-actions">
                <span class="badge {{ $totals['balanced'] ? 'badge-subtle' : 'badge-pending' }}">{{ $totals['balanced'] ? 'Balanced' : 'Out of balance' }}</span>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table ledger-table">
                <thead>
                    <tr><th>Entry Number</th><th>Date</th><th>Description</th><th>Reference</th><th>Recorded By</th><th>Status</th><th class="col-actions">Actions</th></tr>
                </thead>
                <tbody>
                    @forelse ($entries as $entry)
                        <tr>
                            <td><code class="record-code">{{ $entry->entry_number }}</code></td>
                            <td class="numeric">{{ $entry->entry_date?->format('d M Y') }}</td>
                            <td>{{ $entry->description }}</td>
                            <td>{{ $entry->reference ?: '—' }}</td>
                            <td>{{ $entry->user?->name ?? 'System' }}</td>
                            <td><span class="status-badge status-badge--active">{{ ucfirst($entry->status) }}</span></td>
                            <td><a href="{{ route('accounting.journals.show', $entry) }}" class="btn btn-sm btn-outline">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="table-empty-cell">No journal entries recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="ledger-table-footer">{{ $entries->links('ledger.partials.pagination') }}</div>
    </section>
@endsection
