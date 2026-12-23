@extends('layouts.admin')

@section('title', 'New Journal — ProWave Technologies')
@section('page_title', 'Accounting')
@section('page_subtitle', 'New journal entry')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting.css') }}">
    <style>
        .journal-split-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            margin-top: 16px;
        }
        .journal-side-card {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #f8fafc;
            padding: 14px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .journal-side-card--credit { border-top: 3px solid #dc2626; }
        .journal-side-card--debit { border-top: 3px solid #059669; }
        .journal-side-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .journal-side-title {
            margin: 0;
            font-size: 15px;
            font-weight: 700;
            color: #0f172a;
        }
        .journal-side-sub {
            margin: 2px 0 0;
            font-size: 12px;
            color: #64748b;
        }
        .journal-side-row {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px;
            display: grid;
            grid-template-columns: minmax(0, 1fr) 130px auto;
            gap: 8px;
            align-items: start;
        }
        .journal-side-row .journal-row-note {
            grid-column: 1 / -1;
        }
        .target-combo {
            position: relative;
        }
        .target-combo-menu {
            position: absolute;
            top: calc(100% + 4px);
            left: 0;
            right: 0;
            z-index: 40;
            max-height: 240px;
            overflow-y: auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.12);
            padding: 4px;
        }
        .target-combo-group {
            padding: 4px 8px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            background: #f8fafc;
            border-radius: 4px;
            margin-top: 2px;
        }
        .target-combo-item {
            display: block;
            width: 100%;
            text-align: left;
            background: transparent;
            border: 0;
            border-radius: 6px;
            padding: 7px 10px;
            font-size: 13px;
            color: #0f172a;
            cursor: pointer;
        }
        .target-combo-item:hover,
        .target-combo-item.is-active {
            background: #eff6ff;
            color: #1d4ed8;
        }
        .target-combo-empty {
            padding: 10px;
            font-size: 13px;
            color: #64748b;
            text-align: center;
        }
        @media (max-width: 900px) {
            .journal-split-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 575px) {
            .journal-side-row { grid-template-columns: 1fr; }
        }
    </style>
@endpush

@section('content')
    <x-admin.page-header title="New Journal Entry" subtitle="Left side = From / Credit (Cr) · Right side = To / Debit (Dr). Both sides must balance.">
        <x-slot:actions>
            <a href="{{ route('accounting.journals.index') }}" class="btn btn-outline">&larr; Journals</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card ledger-form-card" aria-label="Journal form">
        <div class="card-body">
            @include('ledger.partials.flash')

            <form method="POST" action="{{ route('accounting.journals.store') }}" class="journal-form js-journal-form js-journal-split" data-targets-url="{{ route('accounting.journals.targets') }}">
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
                               value="{{ old('description') }}" maxlength="200" required placeholder="e.g. Payment transfer or party adjustment">
                        @error('description') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field">
                        <label for="reference" class="form-label">Reference</label>
                        <input type="text" id="reference" name="reference" class="form-control @error('reference') is-invalid @enderror"
                               value="{{ old('reference') }}" maxlength="80" autocomplete="off">
                        @error('reference') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="journal-split-grid">
                    {{-- LEFT SIDE: FROM / CREDIT (Cr) --}}
                    <div class="journal-side-card journal-side-card--credit" data-side="credit">
                        <div class="journal-side-head">
                            <div>
                                <h2 class="journal-side-title">From — Credit (Cr)</h2>
                                <p class="journal-side-sub">Paisa / amount kahan se gaya (Account ya Party)</p>
                            </div>
                            <button type="button" class="btn btn-outline btn-sm js-add-side-line" data-side="credit">+ Add Line</button>
                        </div>
                        <div class="js-side-rows" data-side="credit" style="display: flex; flex-direction: column; gap: 8px;">
                            <div class="journal-side-row js-journal-row" data-side="credit">
                                <div>
                                    <label class="form-label" style="font-size: 12px;">Account / Party (Cr) *</label>
                                    <div class="target-combo js-target-combo">
                                        <input type="hidden" name="lines[0][target]" class="js-target-value" required>
                                        <input type="text" class="form-control js-target-search" placeholder="Search account or party..." autocomplete="off">
                                        <div class="target-combo-menu js-target-menu" hidden></div>
                                    </div>
                                    <input type="hidden" name="lines[0][debit]" class="js-line-debit" value="0">
                                </div>
                                <div>
                                    <label class="form-label" style="font-size: 12px;">Amount (Cr) *</label>
                                    <input type="number" name="lines[0][credit]" class="form-control js-line-credit" step="0.01" min="0" value="0" inputmode="decimal" required>
                                </div>
                                <div style="padding-top: 22px;">
                                    <button type="button" class="btn btn-sm btn-danger js-remove-side-line" aria-label="Remove line">&times;</button>
                                </div>
                                <div class="journal-row-note">
                                    <input type="text" name="lines[0][description]" class="form-control" maxlength="200" placeholder="Note (optional)">
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- RIGHT SIDE: TO / DEBIT (Dr) --}}
                    <div class="journal-side-card journal-side-card--debit" data-side="debit">
                        <div class="journal-side-head">
                            <div>
                                <h2 class="journal-side-title">To — Debit (Dr)</h2>
                                <p class="journal-side-sub">Paisa / amount kahan gaya (Account ya Party)</p>
                            </div>
                            <button type="button" class="btn btn-outline btn-sm js-add-side-line" data-side="debit">+ Add Line</button>
                        </div>
                        <div class="js-side-rows" data-side="debit" style="display: flex; flex-direction: column; gap: 8px;">
                            <div class="journal-side-row js-journal-row" data-side="debit">
                                <div>
                                    <label class="form-label" style="font-size: 12px;">Account / Party (Dr) *</label>
                                    <div class="target-combo js-target-combo">
                                        <input type="hidden" name="lines[1][target]" class="js-target-value" required>
                                        <input type="text" class="form-control js-target-search" placeholder="Search account or party..." autocomplete="off">
                                        <div class="target-combo-menu js-target-menu" hidden></div>
                                    </div>
                                    <input type="hidden" name="lines[1][credit]" class="js-line-credit" value="0">
                                </div>
                                <div>
                                    <label class="form-label" style="font-size: 12px;">Amount (Dr) *</label>
                                    <input type="number" name="lines[1][debit]" class="form-control js-line-debit" step="0.01" min="0" value="0" inputmode="decimal" required>
                                </div>
                                <div style="padding-top: 22px;">
                                    <button type="button" class="btn btn-sm btn-danger js-remove-side-line" aria-label="Remove line">&times;</button>
                                </div>
                                <div class="journal-row-note">
                                    <input type="text" name="lines[1][description]" class="form-control" maxlength="200" placeholder="Note (optional)">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                @error('lines') <p class="form-error" style="margin-top: 10px;">{{ $message }}</p> @enderror

                <dl class="total-list journal-totals" style="margin-top: 14px;">
                    <div><dt>Total Credit (From)</dt><dd id="journalCredit">0.00</dd></div>
                    <div><dt>Total Debit (To)</dt><dd id="journalDebit">0.00</dd></div>
                    <div><dt>Difference</dt><dd id="journalDifference">0.00</dd></div>
                </dl>

                <div class="form-footer">
                    <a href="{{ route('accounting.journals.index') }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary js-submit-btn">Post journal</button>
                </div>
            </form>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/accounting.js') }}?v={{ filemtime(public_path('assets/js/accounting.js')) }}" defer></script>
@endpush
