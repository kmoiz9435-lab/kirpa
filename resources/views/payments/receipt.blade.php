@extends('layouts.admin')

@section('title', 'Receipt Voucher — ProWave Technologies')
@section('page_title', 'Vouchers')
@section('page_subtitle', 'Receipt Voucher (Debit / Incoming)')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/payments.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Receipt Voucher" subtitle="Record an incoming receipt voucher against outstanding bills or as an advance.">
        <x-slot:actions>
            <a href="{{ route('payments.history') }}" class="btn btn-outline">&larr; Payment history</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card payment-form-card" aria-label="Receive payment form">
        <div class="card-body">
            @include('payments.partials.flash')

            <form method="POST" action="{{ route('payments.receipts.store') }}" class="payment-form js-payment-form">
                @csrf

                <div class="payment-form-grid">
                    <div class="payment-form-main">
                        <section class="card" aria-label="Receipt details">
                            <div class="card-header">
                                <div class="card-header-text">
                                    <h2 class="card-title">Receipt Voucher Details</h2>
                                    <p class="card-subtitle">Party, amount, cash/bank account and receipt mode.</p>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="form-grid">
                                    <div class="form-field">
                                        <span class="form-label">Voucher No.</span>
                                        <div class="form-control form-control-static"><code class="record-code">{{ $suggestedNumber }}</code></div>
                                        <p class="form-help">Generated automatically and unique.</p>
                                    </div>

                                    <div class="form-field">
                                        <label for="party_id" class="form-label">Customer <span class="required" aria-hidden="true">*</span></label>
                                        <select id="party_id" name="party_id" class="form-control js-party-select @error('party_id') is-invalid @enderror" required>
                                            <option value="" disabled @selected(! old('party_id', request()->integer('party_id')))>Select customer</option>
                                            @foreach ($parties as $party)
                                                <option value="{{ $party->id }}" @selected((int) old('party_id', request()->integer('party_id')) === $party->id)>{{ $party->party_name }} ({{ $party->party_code }})</option>
                                            @endforeach
                                        </select>
                                        @error('party_id') <p class="form-error">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="form-field">
                                        <label for="payment_date" class="form-label">Payment date <span class="required" aria-hidden="true">*</span></label>
                                        <input type="date" id="payment_date" name="payment_date"
                                               class="form-control @error('payment_date') is-invalid @enderror"
                                               value="{{ old('payment_date', now()->toDateString()) }}" required>
                                        @error('payment_date') <p class="form-error">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="form-field">
                                        <label for="amount" class="form-label">Amount received <span class="required" aria-hidden="true">*</span></label>
                                        <input type="number" id="amount" name="amount" class="form-control js-amount @error('amount') is-invalid @enderror"
                                               value="{{ old('amount', request()->query('amount')) }}" step="0.01" min="0.01" required inputmode="decimal">
                                        @error('amount') <p class="form-error">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="form-field">
                                        <label for="method" class="form-label">Payment method <span class="required" aria-hidden="true">*</span></label>
                                        <select id="method" name="method" class="form-control @error('method') is-invalid @enderror" required>
                                            @foreach ($methods as $value => $label)
                                                <option value="{{ $value }}" @selected(old('method') === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        @error('method') <p class="form-error">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="form-field">
                                        <label for="account_id" class="form-label">Cash / bank account <span class="required" aria-hidden="true">*</span></label>
                                        <select id="account_id" name="account_id" class="form-control @error('account_id') is-invalid @enderror" required>
                                            <option value="" disabled>Select account</option>
                                            @foreach ($accounts as $account)
                                                <option value="{{ $account->id }}" data-type="{{ strtolower($account->account_type) }}" @selected(old('account_id') == $account->id)>{{ $account->account_name }} ({{ ucfirst($account->account_type) }})</option>
                                            @endforeach
                                        </select>
                                        @error('account_id') <p class="form-error">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="form-field">
                                        <label for="reference" class="form-label">Reference number</label>
                                        <input type="text" id="reference" name="reference" class="form-control @error('reference') is-invalid @enderror"
                                               value="{{ old('reference') }}" maxlength="80" autocomplete="off">
                                        @error('reference') <p class="form-error">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="form-field">
                                        <span class="form-label">Receipt mode</span>
                                        <label style="display: flex; align-items: center; gap: 8px; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px; background: #f8fafc; cursor: pointer;">
                                            <input type="checkbox" name="is_advance" id="is_advance" value="1" class="js-advance-toggle" @checked(old('is_advance'))>
                                            <span style="font-size: 13px; font-weight: 500; color: #0f172a;">Advance Receipt (Without Bill)</span>
                                        </label>
                                    </div>

                                    <div class="form-field form-field--wide">
                                        <label for="notes" class="form-label">Notes</label>
                                        <textarea id="notes" name="notes" rows="2" maxlength="1000" class="form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                                        @error('notes') <p class="form-error">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="card js-allocations-card" aria-label="Outstanding invoices">
                            <div class="card-header">
                                <div class="card-header-text">
                                    <h2 class="card-title">Outstanding Sale Invoices</h2>
                                    <p class="card-subtitle">Select invoices and enter amounts. Allocated total must equal the amount received.</p>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="data-table payment-table allocation-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Select</th>
                                            <th scope="col">Invoice</th>
                                            <th scope="col">Date</th>
                                            <th scope="col" class="text-right">Outstanding</th>
                                            <th scope="col" class="text-right">Allocate</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($invoices as $invoice)
                                            <tr class="js-allocation-row" data-party-id="{{ $invoice->party_id }}" hidden>
                                                <td><input type="checkbox" class="js-allocate-check" aria-label="Select invoice {{ $invoice->invoice_number }}"></td>
                                                <td><code class="record-code">{{ $invoice->invoice_number }}</code></td>
                                                <td class="numeric">{{ $invoice->sale_date?->format('d M Y') }}</td>
                                                <td class="text-right numeric" data-outstanding="{{ $invoice->due_amount }}">{{ number_format((float) $invoice->due_amount, 2) }}</td>
                                                <td class="text-right">
                                                    <input type="number" name="allocations[{{ $invoice->id }}]" class="form-control js-allocation-input"
                                                           value="0" step="0.01" min="0" max="{{ $invoice->due_amount }}" disabled inputmode="decimal">
                                                </td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="table-empty-cell">No outstanding sale invoices.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            @error('allocations') <p class="form-error allocation-error">{{ $message }}</p> @enderror
                        </section>
                    </div>

                    <aside class="payment-form-side">
                        <section class="card" aria-label="Receipt summary">
                            <div class="card-header">
                                <div class="card-header-text">
                                    <h2 class="card-title">Summary</h2>
                                    <p class="card-subtitle">Live allocation check.</p>
                                </div>
                            </div>
                            <div class="card-body">
                                <dl class="total-list">
                                    <div><dt>Amount received</dt><dd id="receiptAmount">0.00</dd></div>
                                    <div><dt>Allocated</dt><dd id="allocatedTotal">0.00</dd></div>
                                    <div><dt>Remaining to allocate</dt><dd id="remainingTotal">0.00</dd></div>
                                </dl>
                                <p class="form-help">Receipt vouchers reduce Debit (Dr) balance and increase the selected cash/bank account.</p>
                            </div>
                        </section>
                    </aside>
                </div>

                <div class="form-footer">
                    <a href="{{ route('payments.history') }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary js-submit-btn">Save Receipt Voucher</button>
                </div>
            </form>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/payments.js') }}" defer></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var methodEl = document.getElementById('method');
            var accountEl = document.getElementById('account_id');
            if (!methodEl || !accountEl) return;

            function filterAccounts() {
                var m = (methodEl.value || '').toLowerCase();
                var targetType = m === 'cash' ? 'cash' : (m.indexOf('bank') !== -1 || m === 'online' ? 'bank' : '');
                var firstVisible = null;
                var selectedHidden = false;

                Array.from(accountEl.options).forEach(function (opt) {
                    if (!opt.value) return;
                    var t = (opt.dataset.type || '').toLowerCase();
                    var show = !targetType || t === targetType;
                    opt.hidden = !show;
                    opt.disabled = !show;
                    if (show && !firstVisible) firstVisible = opt.value;
                    if (!show && opt.selected) selectedHidden = true;
                });

                if (selectedHidden) {
                    accountEl.value = firstVisible || '';
                }
            }

            methodEl.addEventListener('change', filterAccounts);
            filterAccounts();
        });
    </script>
@endpush
