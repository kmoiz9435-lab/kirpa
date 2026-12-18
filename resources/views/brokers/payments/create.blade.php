@extends('layouts.admin')

@section('title', 'Pay Broker Commission — ProWave Technologies')
@section('page_title', 'Brokers')
@section('page_subtitle', 'Record broker payout')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/brokers.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Pay Broker Commission" subtitle="Disburse commission payouts against unpaid commissions or opening payable.">
        <x-slot:actions>
            <a href="{{ route('brokers.payments.index') }}" class="btn btn-outline">&larr; Payout history</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card party-form-card" aria-label="Broker payout form">
        <div class="card-body">
            @include('brokers.partials.flash')

            <form method="POST" action="{{ route('brokers.payments.store') }}" class="party-form js-broker-payment-form">
                @csrf

                <div class="broker-payment-grid">
                    <div>
                        <section class="card" aria-label="Payout details" style="margin-bottom:20px;">
                            <div class="card-header">
                                <div class="card-header-text">
                                    <h2 class="card-title">Payment Details</h2>
                                    <p class="card-subtitle">Voucher {{ $suggestedNumber }} · select broker and account.</p>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="form-grid">
                                    <div class="form-field">
                                        <span class="form-label">Voucher number</span>
                                        <div class="form-control form-control-static"><code class="record-code">{{ $suggestedNumber }}</code></div>
                                    </div>

                                    <div class="form-field">
                                        <label for="broker_id" class="form-label">Broker <span class="required" aria-hidden="true">*</span></label>
                                        <select id="broker_id" name="broker_id" class="form-control js-broker-select @error('broker_id') is-invalid @enderror" required>
                                            <option value="">Select broker</option>
                                            @foreach ($brokers as $broker)
                                                <option value="{{ $broker->id }}"
                                                        data-opening-due="{{ $openingDues[$broker->id] ?? 0 }}"
                                                        @selected((int) old('broker_id', $selectedBrokerId) === $broker->id)>
                                                    {{ $broker->broker_name }} ({{ $broker->broker_code }})
                                                </option>
                                            @endforeach
                                        </select>
                                        @error('broker_id') <p class="form-error">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="form-field">
                                        <label for="payment_date" class="form-label">Payment date <span class="required" aria-hidden="true">*</span></label>
                                        <input type="date" id="payment_date" name="payment_date"
                                               class="form-control @error('payment_date') is-invalid @enderror"
                                               value="{{ old('payment_date', now()->toDateString()) }}" required>
                                        @error('payment_date') <p class="form-error">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="form-field">
                                        <label for="amount" class="form-label">Total amount paid <span class="required" aria-hidden="true">*</span></label>
                                        <input type="number" id="amount" name="amount" class="form-control js-amount @error('amount') is-invalid @enderror"
                                               value="{{ old('amount') }}" step="0.01" min="0.01" required inputmode="decimal">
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
                                            <option value="">Select account</option>
                                            @foreach ($accounts as $account)
                                                <option value="{{ $account->id }}" @selected((int) old('account_id') === $account->id)>{{ $account->account_name }} ({{ ucfirst($account->account_type) }})</option>
                                            @endforeach
                                        </select>
                                        @error('account_id') <p class="form-error">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="form-field">
                                        <label for="reference" class="form-label">Reference</label>
                                        <input type="text" id="reference" name="reference" class="form-control @error('reference') is-invalid @enderror"
                                               value="{{ old('reference') }}" maxlength="80" autocomplete="off">
                                        @error('reference') <p class="form-error">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="form-field form-field--wide">
                                        <label for="notes" class="form-label">Notes</label>
                                        <textarea id="notes" name="notes" rows="2" maxlength="1000" class="form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                                        @error('notes') <p class="form-error">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="card" aria-label="Outstanding commissions">
                            <div class="card-header">
                                <div class="card-header-text">
                                    <h2 class="card-title">Outstanding Commissions &amp; Opening Balance</h2>
                                    <p class="card-subtitle">Check rows and enter amounts. Total allocated must match the amount paid.</p>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="data-table party-table broker-allocation-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Select</th>
                                            <th scope="col">Reference</th>
                                            <th scope="col">Date</th>
                                            <th scope="col" class="text-right">Outstanding</th>
                                            <th scope="col" class="text-right">Allocate</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr class="js-opening-row" hidden>
                                            <td><input type="checkbox" class="js-opening-check" aria-label="Allocate to opening payable"></td>
                                            <td><strong>Opening Payable Balance</strong></td>
                                            <td>—</td>
                                            <td class="text-right numeric" id="openingDueDisplay" data-outstanding="0.00">0.00</td>
                                            <td class="text-right">
                                                <input type="number" name="opening_amount" class="form-control js-opening-input" step="0.01" min="0" value="0" disabled>
                                            </td>
                                        </tr>
                                        @foreach ($commissions as $commission)
                                            @php $oldAlloc = old('allocations.'.$commission->id); @endphp
                                            <tr class="js-allocation-row" data-broker-id="{{ $commission->broker_id }}">
                                                <td>
                                                    <input type="checkbox" class="js-allocate-check" @checked((float) $oldAlloc > 0) aria-label="Select {{ $commission->commission_number }}">
                                                </td>
                                                <td>
                                                    <code class="record-code">{{ $commission->commission_number }}</code>
                                                    <span class="record-subtitle">{{ $commission->sourceLabel() }} {{ $commission->sourceInvoiceNumber() }}</span>
                                                </td>
                                                <td class="numeric">{{ $commission->commission_date?->format('d M Y') }}</td>
                                                <td class="text-right numeric" data-outstanding="{{ (float) $commission->due_amount }}">{{ number_format((float) $commission->due_amount, 2) }}</td>
                                                <td class="text-right">
                                                    <input type="number"
                                                           name="allocations[{{ $commission->id }}]"
                                                           class="form-control js-allocation-input"
                                                           value="{{ $oldAlloc ?? 0 }}"
                                                           step="0.01" min="0" max="{{ (float) $commission->due_amount }}"
                                                           @disabled((float) $oldAlloc <= 0)>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @error('allocations') <p class="form-error" style="padding:12px 16px;">{{ $message }}</p> @enderror
                        </section>
                    </div>

                    <aside>
                        <section class="card" aria-label="Allocation summary">
                            <div class="card-header">
                                <div class="card-header-text">
                                    <h2 class="card-title">Allocation Summary</h2>
                                    <p class="card-subtitle">Totals must balance before saving.</p>
                                </div>
                            </div>
                            <div class="card-body">
                                <dl class="total-list">
                                    <div><dt>Amount Paid</dt><dd id="payAmount">0.00</dd></div>
                                    <div><dt>Total Allocated</dt><dd id="allocatedTotal">0.00</dd></div>
                                    <div class="total-grand"><dt>Unallocated</dt><dd id="remainingTotal">0.00</dd></div>
                                </dl>

                                <div class="form-footer">
                                    <a href="{{ route('brokers.payments.index') }}" class="btn btn-outline">Cancel</a>
                                    <button type="submit" class="btn btn-primary js-submit-btn">Record payout</button>
                                </div>
                            </div>
                        </section>
                    </aside>
                </div>
            </form>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/brokers.js') }}" defer></script>
@endpush
