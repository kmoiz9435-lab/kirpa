@extends('layouts.admin')

@section('title', 'Broker Profile — ProWave Technologies')
@section('page_title', 'Brokers')
@section('page_subtitle', 'Broker profile & commission summary')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/brokers.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="{{ $broker->broker_name }}" subtitle="Broker code: {{ $broker->broker_code }}">
        <x-slot:actions>
            <div class="party-profile-actions">
                <span class="status-badge status-badge--{{ $broker->status }}">
                    <span class="status-badge-dot" aria-hidden="true"></span>
                    {{ ucfirst($broker->status) }}
                </span>
                <a href="{{ route('brokers.payments.create', ['broker_id' => $broker->id]) }}" class="btn btn-primary">Pay Commission</a>
                <a href="{{ route('brokers.ledger.show', $broker) }}" class="btn btn-outline">Ledger</a>
                <a href="{{ route('brokers.edit', $broker) }}" class="btn btn-outline">Edit</a>
                <a href="{{ route('brokers.index') }}" class="btn btn-outline">&larr; Back</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('brokers.partials.flash')

    <div class="party-profile-grid">
        <section class="card" aria-label="Broker information">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Broker Information</h2>
                    <p class="card-subtitle">Commission configuration &amp; status.</p>
                </div>
            </div>
            <div class="card-body">
                <dl class="detail-grid">
                    <div><dt>Broker code</dt><dd><code class="record-code">{{ $broker->broker_code }}</code></dd></div>
                    <div><dt>Broker name</dt><dd>{{ $broker->broker_name }}</dd></div>
                    <div><dt>Applicable deals</dt><dd>{{ ucfirst($broker->applicable_on) }}</dd></div>
                    <div>
                        <dt>Commission rule</dt>
                        <dd>
                            @if ((float) $broker->default_commission_rate > 0)
                                {{ ucfirst(str_replace('_', ' ', $broker->commission_type)) }} · {{ number_format((float) $broker->default_commission_rate, 2) }}{{ $broker->commission_type === 'percent' ? '%' : '' }}
                            @else
                                Set per deal / shipment
                            @endif
                        </dd>
                    </div>
                    <div><dt>Tax / CNIC</dt><dd>{{ $broker->tax_id ?: '—' }}</dd></div>
                    <div><dt>Status</dt><dd>{{ ucfirst($broker->status) }}</dd></div>
                </dl>
            </div>
        </section>

        <section class="card" aria-label="Contact information">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Contact Information</h2>
                    <p class="card-subtitle">Communication details on file.</p>
                </div>
            </div>
            <div class="card-body">
                <dl class="detail-grid">
                    <div><dt>Mobile</dt><dd>{{ $broker->mobile }}</dd></div>
                    <div><dt>WhatsApp</dt><dd>{{ $broker->whatsapp ?: '—' }}</dd></div>
                    <div><dt>Email</dt><dd>{{ $broker->email ?: '—' }}</dd></div>
                    <div><dt>City</dt><dd>{{ $broker->city ?: '—' }}</dd></div>
                    <div><dt>Address</dt><dd>{{ $broker->address ?: '—' }}</dd></div>
                    <div><dt>Notes</dt><dd>{{ $broker->notes ?: '—' }}</dd></div>
                </dl>
            </div>
        </section>
    </div>

    <section class="party-summary-section" aria-label="Broker financial summary">
        <div class="party-section-heading">
            <h2 class="party-section-title">Commission &amp; Payable Summary</h2>
            <a href="{{ route('brokers.commissions.create', ['broker_id' => $broker->id]) }}" class="btn btn-sm btn-outline">+ Manual Commission</a>
        </div>
        <div class="broker-kpi-grid">
            <x-admin.kpi-card label="Deal Volume" :value="number_format($summary['total_deal_volume'], 2)" note="Sales + Purchase brokered value" tone="sky" status="Deals" />
            <x-admin.kpi-card label="Opening Payable" :value="number_format($summary['opening_payable'], 2)" note="Due: {{ number_format($summary['opening_due'], 2) }}" status="Opening" />
            <x-admin.kpi-card label="Earned Commission" :value="number_format($summary['total_commission'], 2)" note="{{ $summary['commission_count'] }} confirmed record(s)" tone="emerald" status="Earned" />
            <x-admin.kpi-card label="Total Paid" :value="number_format($summary['total_paid'], 2)" note="Completed payouts" tone="amber" status="Paid" />
            <x-admin.kpi-card label="Ledger Adjustments" :value="number_format($summary['total_adjustments'], 2)" note="Net manual adjustments" status="Adjustments" />
            <x-admin.kpi-card label="Current Payable" :value="number_format($summary['current_payable'], 2)" note="Balance owed to broker" tone="rose" status="Payable" />
        </div>
    </section>

    <section class="card party-history-card" aria-label="Recent commissions">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Recent Commissions</h2>
                <p class="card-subtitle">Commissions linked to sales, purchases, and manual entries.</p>
            </div>
            <div class="card-actions">
                <a href="{{ route('brokers.commissions.index', ['broker_id' => $broker->id]) }}" class="btn btn-sm btn-outline">View all</a>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table party-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Commission #</th>
                        <th scope="col">Source</th>
                        <th scope="col">Party</th>
                        <th scope="col" class="text-right">Deal Amount</th>
                        <th scope="col" class="text-right">Commission</th>
                        <th scope="col" class="text-right">Due</th>
                        <th scope="col">Payment</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($commissions as $commission)
                        <tr>
                            <td class="numeric">{{ $commission->commission_date?->format('d M Y') }}</td>
                            <td><a href="{{ route('brokers.commissions.show', $commission) }}" class="record-code">{{ $commission->commission_number }}</a></td>
                            <td>{{ $commission->sourceLabel() }} · {{ $commission->sourceInvoiceNumber() }}</td>
                            <td>{{ $commission->party?->party_name ?? '—' }}</td>
                            <td class="text-right numeric">{{ number_format((float) $commission->deal_amount, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $commission->commission_amount, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $commission->due_amount, 2) }}</td>
                            <td>
                                @if ($commission->isCancelled())
                                    <span class="status-badge status-badge--inactive">Cancelled</span>
                                @else
                                    <span class="pay-badge pay-badge--{{ $commission->payment_status }}">{{ ucfirst($commission->payment_status) }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="table-empty-cell">
                                <x-admin.empty-state title="No commissions yet" description="Assign this broker on a Sale or Purchase or record a manual commission." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card party-history-card" aria-label="Recent payments">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Recent Payouts</h2>
                <p class="card-subtitle">Payments disbursed to this broker from cash or bank accounts.</p>
            </div>
            <div class="card-actions">
                <a href="{{ route('brokers.payments.index', ['broker_id' => $broker->id]) }}" class="btn btn-sm btn-outline">View all</a>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table party-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Voucher #</th>
                        <th scope="col">Account</th>
                        <th scope="col">Method</th>
                        <th scope="col" class="text-right">Amount</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($payments as $payment)
                        <tr>
                            <td class="numeric">{{ $payment->payment_date?->format('d M Y') }}</td>
                            <td><a href="{{ route('brokers.payments.show', $payment) }}" class="record-code">{{ $payment->transaction_number }}</a></td>
                            <td>{{ $payment->account?->account_name ?? '—' }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $payment->amount, 2) }}</td>
                            <td>
                                <span class="status-badge status-badge--{{ $payment->isCompleted() ? 'active' : 'inactive' }}">{{ ucfirst($payment->status) }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="table-empty-cell">
                                <x-admin.empty-state title="No payouts recorded" description="Commission payments made to this broker will appear here." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/brokers.js') }}" defer></script>
@endpush
