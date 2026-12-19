@extends('layouts.admin')

@section('title', 'Add Cheque — ProWave Technologies')
@section('page_title', 'Cheques')
@section('page_subtitle', 'Record received or issued cheque')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/payments.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Record Cheque" subtitle="Add a received customer cheque or issued supplier cheque.">
        <x-slot:actions>
            <a href="{{ route('cheques.index') }}" class="btn btn-outline">&larr; All Cheques</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card payment-form-card">
        <div class="card-body">
            @include('payments.partials.flash')

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    <ul style="margin: 0; padding-left: 18px;">
                        @foreach ($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('cheques.store') }}">
                @csrf
                <div class="form-grid">
                    <div class="form-field">
                        <label for="cheque_type" class="form-label">Cheque Type <span class="required">*</span></label>
                        <select id="cheque_type" name="cheque_type" class="form-control" required>
                            <option value="received" @selected(old('cheque_type', 'received') === 'received')>Received (from Customer)</option>
                            <option value="issued" @selected(old('cheque_type') === 'issued')>Issued (to Supplier)</option>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="cheque_number" class="form-label">Cheque Number <span class="required">*</span></label>
                        <input type="text" id="cheque_number" name="cheque_number" class="form-control" value="{{ old('cheque_number') }}" required maxlength="60" placeholder="e.g. CHQ-448821">
                    </div>

                    <div class="form-field">
                        <label for="party_id" class="form-label">Party <span class="required">*</span></label>
                        <select id="party_id" name="party_id" class="form-control" required>
                            <option value="">Select party</option>
                            @foreach ($parties as $party)
                                <option value="{{ $party->id }}" @selected((int) old('party_id') === $party->id)>
                                    {{ $party->party_name }} ({{ ucfirst($party->party_type) }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="cash_account_id" class="form-label">Deposit / Bank Account</label>
                        <select id="cash_account_id" name="cash_account_id" class="form-control">
                            <option value="">Select account (optional)</option>
                            @foreach ($accounts as $acc)
                                <option value="{{ $acc->id }}" @selected((int) old('cash_account_id') === $acc->id)>
                                    {{ $acc->account_name }} ({{ ucfirst($acc->account_type) }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="bank_name" class="form-label">Bank Name</label>
                        <input type="text" id="bank_name" name="bank_name" class="form-control" value="{{ old('bank_name') }}" maxlength="120" placeholder="e.g. HBL, Meezan, UBL">
                    </div>

                    <div class="form-field">
                        <label for="amount" class="form-label">Amount <span class="required">*</span></label>
                        <input type="number" id="amount" name="amount" class="form-control" value="{{ old('amount') }}" step="0.01" min="0.01" required inputmode="decimal" placeholder="0.00">
                    </div>

                    <div class="form-field">
                        <label for="issue_date" class="form-label">Issue Date <span class="required">*</span></label>
                        <input type="date" id="issue_date" name="issue_date" class="form-control" value="{{ old('issue_date', now()->toDateString()) }}" required>
                    </div>

                    <div class="form-field">
                        <label for="cheque_date" class="form-label">Cheque Due Date <span class="required">*</span></label>
                        <input type="date" id="cheque_date" name="cheque_date" class="form-control" value="{{ old('cheque_date', now()->toDateString()) }}" required>
                    </div>

                    <div class="form-field form-field--wide">
                        <label for="notes" class="form-label">Notes (optional)</label>
                        <input type="text" id="notes" name="notes" class="form-control" value="{{ old('notes') }}" maxlength="1000" placeholder="Invoice reference / remarks...">
                    </div>
                </div>

                <div class="form-footer">
                    <a href="{{ route('cheques.index') }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary">Save Cheque</button>
                </div>
            </form>
        </div>
    </section>
@endsection
