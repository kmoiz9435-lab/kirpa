@extends('layouts.admin')

@section('title', 'Ledger Adjustment — ProWave Technologies')
@section('page_title', 'Accounting')
@section('page_subtitle', 'Manual ledger adjustment')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Manual Ledger Adjustment" subtitle="{{ $party->party_name }} ({{ $party->party_code }})">
        <x-slot:actions>
            <a href="{{ route('ledger.show', $party) }}" class="btn btn-outline">&larr; Back to ledger</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card ledger-form-card" aria-label="Ledger adjustment form">
        <div class="card-body">
            @include('ledger.partials.flash')

            <form method="POST" action="{{ route('ledger.adjust.store', $party) }}" class="ledger-form js-ledger-form">
                @csrf

                <div class="form-grid">
                    <div class="form-field">
                        <span class="form-label">Party</span>
                        <div class="form-control form-control-static">{{ $party->party_name }} ({{ $party->party_code }})</div>
                    </div>

                    <div class="form-field">
                        <label for="book" class="form-label">Ledger book <span class="required" aria-hidden="true">*</span></label>
                        <select id="book" name="book" class="form-control @error('book') is-invalid @enderror" required>
                            @foreach ($books as $option)
                                <option value="{{ $option }}" @selected(old('book') === $option)>{{ ucfirst($option) }}</option>
                            @endforeach
                        </select>
                        @error('book') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="direction" class="form-label">Direction <span class="required" aria-hidden="true">*</span></label>
                        <select id="direction" name="direction" class="form-control @error('direction') is-invalid @enderror" required>
                            <option value="increase" @selected(old('direction') === 'increase')>Increase balance</option>
                            <option value="decrease" @selected(old('direction') === 'decrease')>Decrease balance</option>
                        </select>
                        @error('direction') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="amount" class="form-label">Amount <span class="required" aria-hidden="true">*</span></label>
                        <input type="number" id="amount" name="amount" class="form-control @error('amount') is-invalid @enderror"
                               value="{{ old('amount') }}" step="0.01" min="0.01" required inputmode="decimal">
                        @error('amount') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="adjustment_date" class="form-label">Date <span class="required" aria-hidden="true">*</span></label>
                        <input type="date" id="adjustment_date" name="adjustment_date" class="form-control @error('adjustment_date') is-invalid @enderror"
                               value="{{ old('adjustment_date', now()->toDateString()) }}" required>
                        @error('adjustment_date') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="reference" class="form-label">Reference</label>
                        <input type="text" id="reference" name="reference" class="form-control @error('reference') is-invalid @enderror"
                               value="{{ old('reference') }}" maxlength="80" autocomplete="off">
                        @error('reference') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field form-field--wide">
                        <label for="reason" class="form-label">Reason <span class="required" aria-hidden="true">*</span></label>
                        <input type="text" id="reason" name="reason" class="form-control @error('reason') is-invalid @enderror"
                               value="{{ old('reason') }}" maxlength="120" required placeholder="e.g. Write-off approved by management">
                        @error('reason') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="alert alert-info ledger-note">Adjustments never change the party's opening balance and cannot be deleted. They remain permanently in the audit trail.</div>

                <div class="form-footer">
                    <a href="{{ route('ledger.show', $party) }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary js-submit-btn">Record adjustment</button>
                </div>
            </form>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/accounting.js') }}" defer></script>
@endpush
