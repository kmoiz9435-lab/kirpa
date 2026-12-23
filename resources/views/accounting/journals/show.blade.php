@extends('layouts.admin')

@section('title', 'Journal Entry — ProWave Technologies')
@section('page_title', 'Accounting')
@section('page_subtitle', 'Journal details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Journal {{ $entry->entry_number }}" subtitle="{{ $entry->description }}">
        <x-slot:actions>
            <a href="{{ route('accounting.journals.index') }}" class="btn btn-outline">&larr; Journals</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('ledger.partials.flash')

    <section class="card ledger-card" aria-label="Journal details">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Entry Details</h2>
                <p class="card-subtitle">{{ $entry->entry_date?->format('d M Y') }} · Reference {{ $entry->reference ?: '—' }}</p>
            </div>
            <div class="card-actions"><span class="badge badge-subtle">Posted</span></div>
        </div>
        <div class="table-responsive">
            <table class="data-table ledger-table">
                <thead>
                    <tr><th>Account</th><th>Description</th><th class="text-right">Debit</th><th class="text-right">Credit</th></tr>
                </thead>
                <tbody>
                    @foreach ($entry->lines as $line)
                        <tr>
                            <td>
                                @if ($line->party)
                                    <span class="record-name">{{ $line->party->party_name }}</span>
                                    <span class="record-subtitle">{{ $line->party->party_code }} · {{ $line->account?->code }} {{ $line->account?->name }}</span>
                                @else
                                    <span class="record-name">{{ $line->account?->name }}</span>
                                    <span class="record-subtitle">{{ $line->account?->code }}</span>
                                @endif
                            </td>
                            <td>{{ $line->description ?: '—' }}</td>
                            <td class="text-right numeric">{{ (float) $line->debit > 0 ? number_format((float) $line->debit, 2) : '—' }}</td>
                            <td class="text-right numeric">{{ (float) $line->credit > 0 ? number_format((float) $line->credit, 2) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="2">Totals</th>
                        <th class="text-right numeric">{{ number_format((float) $entry->lines->sum('debit'), 2) }}</th>
                        <th class="text-right numeric">{{ number_format((float) $entry->lines->sum('credit'), 2) }}</th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>
@endsection
