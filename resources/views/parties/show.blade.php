@extends('layouts.admin')

@section('title', 'Party Profile — ProWave Technologies')
@section('page_title', 'Parties')
@section('page_subtitle', 'Party profile')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="{{ $party->party_name }}" subtitle="Party code: {{ $party->party_code }}">
        <x-slot:actions>
            <div class="party-profile-actions">
                <span class="type-badge type-badge--{{ $party->party_type }}">{{ ucfirst($party->party_type) }}</span>
                <span class="status-badge status-badge--{{ $party->status }}">
                    <span class="status-badge-dot" aria-hidden="true"></span>
                    {{ ucfirst($party->status) }}
                </span>
                <a href="{{ route('parties.edit', $party) }}" class="btn btn-primary">Edit party</a>
                <a href="{{ route('parties.index') }}" class="btn btn-outline">&larr; Back to parties</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('parties.partials.flash')

    <div class="party-profile-grid">
        <section class="card" aria-label="Party information">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Party Information</h2>
                    <p class="card-subtitle">Identity and classification.</p>
                </div>
            </div>
            <div class="card-body">
                <dl class="detail-grid">
                    <div><dt>Party code</dt><dd><code class="record-code">{{ $party->party_code }}</code></dd></div>
                    <div><dt>Party name</dt><dd>{{ $party->party_name }}</dd></div>
                    <div><dt>Party type</dt><dd><span class="type-badge type-badge--{{ $party->party_type }}">{{ ucfirst($party->party_type) }}</span></dd></div>
                    <div><dt>Status</dt><dd>{{ ucfirst($party->status) }}</dd></div>
                    <div><dt>Created</dt><dd>{{ $party->created_at?->format('d M Y, H:i') }}</dd></div>
                    <div><dt>Last updated</dt><dd>{{ $party->updated_at?->format('d M Y, H:i') }}</dd></div>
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
                    <div><dt>Mobile</dt><dd>{{ $party->mobile }}</dd></div>
                    <div><dt>WhatsApp</dt><dd>{{ $party->whatsapp ?: '—' }}</dd></div>
                    <div><dt>Email</dt><dd>{{ $party->email ?: '—' }}</dd></div>
                    <div><dt>City</dt><dd>{{ $party->city ?: '—' }}</dd></div>
                    <div><dt>Address</dt><dd>{{ $party->address ?: '—' }}</dd></div>
                    <div><dt>Notes</dt><dd>{{ $party->notes ?: '—' }}</dd></div>
                </dl>
            </div>
        </section>
    </div>

    <section class="card party-opening-card" aria-label="Opening balances">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Opening Balances</h2>
                <p class="card-subtitle">Debit (Dr) and Credit (Cr) balances are stored and reported separately.</p>
            </div>
        </div>
        <div class="card-body">
            <div class="party-balance-grid">
                <div class="party-balance party-balance--receivable">
                    <span class="party-balance-label">Opening Debit (Dr)</span>
                    <span class="party-balance-value">{{ number_format($summary['opening_receivable'], 2) }}</span>
                    <span class="party-balance-note">Amount this party owes you at the start</span>
                </div>
                <div class="party-balance party-balance--payable">
                    <span class="party-balance-label">Opening Credit (Cr)</span>
                    <span class="party-balance-value">{{ number_format($summary['opening_payable'], 2) }}</span>
                    <span class="party-balance-note">Amount you owe this party at the start</span>
                </div>
            </div>
        </div>
    </section>

    <section class="party-summary-section" aria-label="Accounting summary">
        <div class="party-section-heading">
            <h2 class="party-section-title">Accounting Summary</h2>
            <span class="badge {{ $summary['transactions_integrated'] ? 'badge-subtle' : 'badge-pending' }}">{{ $summary['transactions_integrated'] ? 'Live data' : 'Awaiting transaction modules' }}</span>
        </div>
        <div class="party-kpi-grid">
            @if ($summary['total_sales'] > 0)
                <x-admin.kpi-card
                    label="Total Sales"
                    :value="number_format($summary['total_sales'], 2)"
                    note="From confirmed sale invoices"
                    tone="sky"
                    status="Live"
                />
            @else
                <x-admin.kpi-card label="Total Sales" value="—" note="Awaiting Sales module" />
            @endif
            @if ($summary['total_purchases'] > 0)
                <x-admin.kpi-card
                    label="Total Purchases"
                    :value="number_format($summary['total_purchases'], 2)"
                    note="From confirmed purchase invoices"
                    status="Live"
                />
            @else
                <x-admin.kpi-card label="Total Purchases" value="—" note="Awaiting Purchases module" />
            @endif
            @if ($summary['total_received'] > 0)
                <x-admin.kpi-card
                    label="Total Received"
                    :value="number_format($summary['total_received'], 2)"
                    note="Payments on sale invoices"
                    tone="emerald"
                    status="Live"
                />
            @else
                <x-admin.kpi-card label="Total Received" value="—" note="Awaiting Payments module" tone="emerald" />
            @endif
            @if ($summary['total_paid'] > 0)
                <x-admin.kpi-card
                    label="Total Paid"
                    :value="number_format($summary['total_paid'], 2)"
                    note="Payments on purchase invoices"
                    tone="amber"
                    status="Live"
                />
            @else
                <x-admin.kpi-card label="Total Paid" value="—" note="Awaiting Payments module" tone="amber" />
            @endif
            <x-admin.kpi-card
                label="Current Receivable"
                :value="number_format($summary['current_receivable'], 2)"
                :note="$summary['current_receivable'] != $summary['opening_receivable'] ? 'Opening balance + sale dues − receipts' : 'Opening balance only — no transactions recorded'"
                :status="$summary['transactions_integrated'] ? 'Live' : 'Opening'"
            />
            <x-admin.kpi-card
                label="Current Payable"
                :value="number_format($summary['current_payable'], 2)"
                :note="$summary['current_payable'] != $summary['opening_payable'] ? 'Opening balance + purchase dues − payments' : 'Opening balance only — no transactions recorded'"
                tone="indigo"
                :status="$summary['transactions_integrated'] ? 'Live' : 'Opening'"
            />
        </div>
    </section>

    <section class="card party-history-card" aria-label="Transaction history">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Transaction History</h2>
                <p class="card-subtitle">Sales, purchases and payments will appear here when those modules are connected.</p>
            </div>
            <div class="card-actions">
                <span class="badge {{ $transactions->count() ? 'badge-subtle' : 'badge-pending' }}">{{ $transactions->count() ? 'Live' : 'Empty' }}</span>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table party-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Transaction</th>
                        <th scope="col">Reference</th>
                        <th scope="col" class="text-right">Debit</th>
                        <th scope="col" class="text-right">Credit</th>
                        <th scope="col" class="text-right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($transactions as $transaction)
                        <tr>
                            <td class="numeric">{{ $transaction['date']?->format('d M Y') }}</td>
                            <td>{{ $transaction['type'] }}</td>
                            <td><a href="{{ $transaction['url'] }}" class="record-code">{{ $transaction['invoice'] }}</a></td>
                            <td class="text-right numeric">{{ $transaction['type'] === 'Sale' ? number_format($transaction['total'], 2) : '—' }}</td>
                            <td class="text-right numeric">{{ $transaction['type'] === 'Purchase' ? number_format($transaction['total'], 2) : '—' }}</td>
                            <td class="text-right numeric">{{ number_format($transaction['due'], 2) }} due</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No transactions recorded"
                                    description="Sales, purchases and payment records will be shown here automatically once those modules are implemented. No sample transactions are generated."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card party-history-card" aria-label="Party ledger">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Party Ledger</h2>
                <p class="card-subtitle">A clean foundation is in place for future ledger integration.</p>
            </div>
            <div class="card-actions"><span class="badge badge-pending">Not connected</span></div>
        </div>
        <div class="card-body">
            <x-admin.empty-state
                title="Ledger not connected yet"
                description="Opening receivables and payables are stored separately today. The ledger will populate from real sales, purchase and payment records in a later step."
            />
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/parties.js') }}" defer></script>
@endpush
