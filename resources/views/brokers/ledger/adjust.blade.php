@extends('layouts.admin')

@section('title', 'Broker Ledger Adjustment — ProWave Technologies')
@section('page_title', 'Brokers')
@section('page_subtitle', 'Manual broker ledger adjustment')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/brokers.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Manual Broker Adjustment" subtitle="{{ $broker->broker_name }} ({{ $broker->broker_code }})">
        <x-slot:actions>
            <a href="{{ route('brokers.ledger.show', $broker) }}" class="btn btn-outline">&larr; Back to ledger</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card party-form-card" aria-label="Broker adjustment form">
        <div class="card-body">
            @include('brokers.partials.flash')

            <form method="POST" action="{{ route('brokers.ledger.adjust.store', $broker) }}" class="party-form js-broker-adjust-form">
                @csrf

                <div class="form-grid">
                    <div class="form-field">
                        <span class="form-label">Broker</span>
                        <div class="form-control form-control-static">{{ $broker->broker_name }} ({{ $broker->broker_code }})</div>
                    </div>

                    <div class="form-field">
                        <span class="form-label">Current Payable</span>
                        <div class="form-control form-control-static"><strong>{{ number_format($summary['current_payable'], 2) }}</strong></div>
                    </div>

                    <div class="form-field">
                        <label for="direction" class="form-label">Direction <span class="required" aria-hidden="true">*</span></label>
                        <select id="direction" name="direction" class="form-control @error('direction') is-invalid @enderror" required>
                            <option value="increase" @selected(old('direction') === 'increase')>Increase payable (add commission/bonus)</option>
                            <option value="decrease" @selected(old('direction') === 'decrease')>Decrease payable (deduction/waiver)</option>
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
                               value="{{ old('reason') }}" maxlength="120" required placeholder="e.g. Year-end brokerage bonus or deduction">
                        @error('reason') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="alert alert-info" style="margin-top:16px;">Adjustments post balanced accounting entries to Broker Commission Expense (4200) and Broker Commission Payable (1310).</div>

                <div class="form-footer">
                    <a href="{{ route('brokers.ledger.show', $broker) }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary js-submit-btn">Record adjustment</button>
                </div>
            </form>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/brokers.js') }}" defer></script>
@endpush
