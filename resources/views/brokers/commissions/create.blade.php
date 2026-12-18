@extends('layouts.admin')

@section('title', 'Record Manual Commission — ProWave Technologies')
@section('page_title', 'Brokers')
@section('page_subtitle', 'Manual broker commission')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/brokers.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Record Manual Commission" subtitle="Log an ad-hoc brokerage fee outside a Sale or Purchase invoice.">
        <x-slot:actions>
            <a href="{{ route('brokers.commissions.index') }}" class="btn btn-outline">&larr; Back to commissions</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card party-form-card" aria-label="Manual commission form">
        <div class="card-body">
            @include('brokers.partials.flash')

            <form method="POST" action="{{ route('brokers.commissions.store') }}" class="party-form js-commission-form">
                @csrf

                <div class="party-code-banner">
                    <span class="party-code-label">Commission number</span>
                    <code class="record-code">{{ $suggestedNumber }}</code>
                    <span class="party-code-hint">Estimated amount: <strong id="commissionPreview">0.00</strong></span>
                </div>

                <div class="form-grid">
                    <div class="form-field">
                        <label for="broker_id" class="form-label">Broker <span class="required" aria-hidden="true">*</span></label>
                        <select id="broker_id" name="broker_id" class="form-control @error('broker_id') is-invalid @enderror" required>
                            <option value="">Select broker</option>
                            @foreach ($brokers as $broker)
                                <option value="{{ $broker->id }}"
                                        data-commission-type="{{ $broker->commission_type }}"
                                        data-commission-rate="{{ (float) $broker->default_commission_rate }}"
                                        @selected((int) old('broker_id', $selectedBrokerId) === $broker->id)>
                                    {{ $broker->broker_name }} ({{ $broker->broker_code }})
                                </option>
                            @endforeach
                        </select>
                        @error('broker_id') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="commission_date" class="form-label">Commission date <span class="required" aria-hidden="true">*</span></label>
                        <input type="date" id="commission_date" name="commission_date" class="form-control @error('commission_date') is-invalid @enderror"
                               value="{{ old('commission_date', now()->toDateString()) }}" required>
                        @error('commission_date') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="party_id" class="form-label">Party (Optional)</label>
                        <select id="party_id" name="party_id" class="form-control @error('party_id') is-invalid @enderror">
                            <option value="">None</option>
                            @foreach ($parties as $party)
                                <option value="{{ $party->id }}" @selected((int) old('party_id') === $party->id)>{{ $party->party_name }} ({{ $party->party_code }})</option>
                            @endforeach
                        </select>
                        @error('party_id') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="commission_type" class="form-label">Commission type <span class="required" aria-hidden="true">*</span></label>
                        <select id="commission_type" name="commission_type" class="form-control @error('commission_type') is-invalid @enderror" required>
                            <option value="fixed" @selected(old('commission_type', 'fixed') === 'fixed')>Fixed amount</option>
                            <option value="percent" @selected(old('commission_type') === 'percent')>Percentage (%)</option>
                            <option value="per_unit" @selected(old('commission_type') === 'per_unit')>Per unit</option>
                        </select>
                        @error('commission_type') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="deal_amount" class="form-label">Deal amount</label>
                        <input type="number" id="deal_amount" name="deal_amount" class="form-control @error('deal_amount') is-invalid @enderror"
                               value="{{ old('deal_amount', 0) }}" step="0.01" min="0" inputmode="decimal">
                        @error('deal_amount') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="deal_quantity" class="form-label">Deal quantity</label>
                        <input type="number" id="deal_quantity" name="deal_quantity" class="form-control @error('deal_quantity') is-invalid @enderror"
                               value="{{ old('deal_quantity', 0) }}" step="0.001" min="0" inputmode="decimal">
                        @error('deal_quantity') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="commission_rate" class="form-label">Commission rate / amount <span class="required" aria-hidden="true">*</span></label>
                        <input type="number" id="commission_rate" name="commission_rate" class="form-control @error('commission_rate') is-invalid @enderror"
                               value="{{ old('commission_rate') }}" step="0.01" min="0.01" required inputmode="decimal">
                        @error('commission_rate') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field form-field--wide">
                        <label for="notes" class="form-label">Notes</label>
                        <textarea id="notes" name="notes" rows="2" maxlength="1000" class="form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                        @error('notes') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="form-footer">
                    <a href="{{ route('brokers.commissions.index') }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary js-submit-btn">Record commission</button>
                </div>
            </form>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/brokers.js') }}" defer></script>
@endpush
