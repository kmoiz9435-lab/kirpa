@extends('layouts.admin')

@section('title', 'New Journal — ProWave Technologies')
@section('page_title', 'Accounting')
@section('page_subtitle', 'New journal entry')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="New Journal Entry" subtitle="Debits and credits must balance before posting.">
        <x-slot:actions>
            <a href="{{ route('accounting.journals.index') }}" class="btn btn-outline">&larr; Journals</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card ledger-form-card" aria-label="Journal form">
        <div class="card-body">
            @include('ledger.partials.flash')

            <form method="POST" action="{{ route('accounting.journals.store') }}" class="journal-form js-journal-form">
                @csrf

                <div class="form-grid">
                    <div class="form-field">
                        <span class="form-label">Entry number</span>
                        <div class="form-control form-control-static"><code class="record-code">{{ $suggestedNumber }}</code></div>
                    </div>
                    <div class="form-field">
                        <label for="entry_date" class="form-label">Date <span class="required" aria-hidden="true">*</span></label>
                        <input type="date" id="entry_date" name="entry_date" class="form-control @error('entry_date') is-invalid @enderror"
                               value="{{ old('entry_date', now()->toDateString()) }}" required>
                        @error('entry_date') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field">
                        <label for="description" class="form-label">Description <span class="required" aria-hidden="true">*</span></label>
                        <input type="text" id="description" name="description" class="form-control @error('description') is-invalid @enderror"
                               value="{{ old('description') }}" maxlength="200" required>
                        @error('description') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field">
                        <label for="reference" class="form-label">Reference</label>
                        <input type="text" id="reference" name="reference" class="form-control @error('reference') is-invalid @enderror"
                               value="{{ old('reference') }}" maxlength="80" autocomplete="off">
                        @error('reference') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="journal-lines" id="journalLines">
                    <table class="data-table ledger-table">
                        <thead>
                            <tr><th>Account</th><th>Description</th><th class="text-right">Debit</th><th class="text-right">Credit</th><th class="col-remove">&nbsp;</th></tr>
                        </thead>
                        <tbody>
                            @for ($i = 0; $i < 2; $i++)
                                <tr class="js-journal-row">
                                    <td>
                                        <select name="lines[{{ $i }}][chart_account_id]" class="form-control" required>
                                            <option value="" disabled>Select account</option>
                                            @foreach ($accounts as $account)
                                                <option value="{{ $account->id }}">{{ $account->code }} — {{ $account->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td><input type="text" name="lines[{{ $i }}][description]" class="form-control" maxlength="200"></td>
                                    <td><input type="number" name="lines[{{ $i }}][debit]" class="form-control js-line-debit" step="0.01" min="0" value="0" inputmode="decimal"></td>
                                    <td><input type="number" name="lines[{{ $i }}][credit]" class="form-control js-line-credit" step="0.01" min="0" value="0" inputmode="decimal"></td>
                                    <td><button type="button" class="btn btn-sm btn-danger js-remove-line" aria-label="Remove line">&times;</button></td>
                                </tr>
                            @endfor
                        </tbody>
                    </table>
                </div>
                <button type="button" class="btn btn-outline btn-sm js-add-line" id="addJournalLine">Add line</button>
                @error('lines') <p class="form-error">{{ $message }}</p> @enderror

                <dl class="total-list journal-totals">
                    <div><dt>Total debit</dt><dd id="journalDebit">0.00</dd></div>
                    <div><dt>Total credit</dt><dd id="journalCredit">0.00</dd></div>
                    <div><dt>Difference</dt><dd id="journalDifference">0.00</dd></div>
                </dl>

                <div class="form-footer">
                    <a href="{{ route('accounting.journals.index') }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary js-submit-btn">Post journal</button>
                </div>
            </form>
        </div>
    </section>

    <template id="journalLineTemplate">
        <tr class="js-journal-row">
            <td>
                <select name="lines[__INDEX__][chart_account_id]" class="form-control" required>
                    <option value="" disabled>Select account</option>
                    @foreach ($accounts as $account)
                        <option value="{{ $account->id }}">{{ $account->code }} — {{ $account->name }}</option>
                    @endforeach
                </select>
            </td>
            <td><input type="text" name="lines[__INDEX__][description]" class="form-control" maxlength="200"></td>
            <td><input type="number" name="lines[__INDEX__][debit]" class="form-control js-line-debit" step="0.01" min="0" value="0" inputmode="decimal"></td>
            <td><input type="number" name="lines[__INDEX__][credit]" class="form-control js-line-credit" step="0.01" min="0" value="0" inputmode="decimal"></td>
            <td><button type="button" class="btn btn-sm btn-danger js-remove-line" aria-label="Remove line">&times;</button></td>
        </tr>
    </template>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/accounting.js') }}" defer></script>
@endpush
