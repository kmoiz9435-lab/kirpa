@extends('layouts.admin')

@section('title', 'Brokers — ProWave Technologies')
@section('page_title', 'Brokers')
@section('page_subtitle', 'Commission agents, commissions & payouts')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/brokers.css') }}">
    <style>
        .broker-table thead th {
            padding: 9px 10px;
            font-size: 0.68rem;
            white-space: nowrap;
        }
        .broker-table tbody td {
            padding: 9px 10px;
            font-size: 0.78rem;
            vertical-align: middle;
        }
        .broker-action-menu summary {
            list-style: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            font-size: 0.75rem;
        }
        .broker-action-menu summary::-webkit-details-marker { display: none; }
        .broker-action-dropdown {
            position: absolute;
            right: 0;
            top: calc(100% + 4px);
            z-index: 30;
            min-width: 120px;
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.12);
            padding: 4px;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .broker-action-dropdown .btn {
            border: 0;
            justify-content: flex-start;
            width: 100%;
            font-size: 0.76rem;
            padding: 5px 8px;
        }
        .broker-mobile-list {
            display: none;
            gap: 10px;
            padding: 10px;
        }
        .broker-mobile-card {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #fff;
            padding: 12px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .broker-mobile-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 8px;
        }
        .broker-mobile-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6px 10px;
            margin: 0;
        }
        .broker-mobile-grid dt {
            font-size: 0.65rem;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.03em;
        }
        .broker-mobile-grid dd {
            margin: 0;
            font-size: 0.78rem;
            font-weight: 600;
            color: #0f172a;
            word-break: break-word;
        }
        .broker-mobile-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .broker-mobile-actions .btn {
            flex: 1 1 calc(50% - 6px);
            justify-content: center;
            font-size: 0.75rem;
            padding: 5px 8px;
        }
        @media (max-width: 900px) {
            .broker-table-wrap { display: none; }
            .broker-mobile-list { display: grid; }
        }
        @media (max-width: 360px) {
            .broker-mobile-card { padding: 10px; }
            .broker-mobile-grid { grid-template-columns: 1fr; }
            .broker-mobile-actions .btn { flex: 1 1 100%; }
        }
    </style>
@endpush

@section('content')
    <x-admin.page-header
        title="Brokers"
        subtitle="Manage commission agents, track brokerage on deals, and settle commission payouts."
    >
        <x-slot:actions>
            <a href="{{ route('brokers.commissions.index') }}" class="btn btn-outline">Commissions</a>
            <a href="{{ route('brokers.payments.index') }}" class="btn btn-outline">Payout History</a>
            <a href="{{ route('brokers.payments.create') }}" class="btn btn-outline">Pay Commission</a>
            <a href="{{ route('brokers.create') }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="12" y1="5" x2="12" y2="19" />
                    <line x1="5" y1="12" x2="19" y2="12" />
                </svg>
                <span>Add New Broker</span>
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('brokers.partials.flash')

    <section class="broker-kpi-strip" aria-label="Broker overview">
        <x-admin.kpi-card label="Total Brokers" :value="number_format($stats['total_brokers'], 0)" note="Registered agents" status="Brokers" />
        <x-admin.kpi-card label="Active Brokers" :value="number_format($stats['active_brokers'], 0)" note="Available on deals" tone="emerald" status="Active" />
        <x-admin.kpi-card label="Total Commission" :value="number_format($stats['total_commission'], 2)" note="Confirmed commissions" tone="sky" status="Earned" />
        <x-admin.kpi-card label="Total Paid" :value="number_format($stats['total_paid'], 2)" note="Completed payouts" tone="amber" status="Paid" />
        <x-admin.kpi-card label="Outstanding Payable" :value="number_format($stats['outstanding_payable'], 2)" note="Includes opening & adjustments" tone="rose" status="Payable" />
    </section>

    <section class="card party-card" aria-label="Broker list">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Brokers</h2>
                <p class="card-subtitle">{{ $brokers->total() }} {{ $brokers->total() === 1 ? 'broker' : 'brokers' }} registered</p>
            </div>
            <div class="card-actions"><span class="badge badge-subtle">Commission Agents</span></div>
        </div>

        <form method="GET" action="{{ route('brokers.index') }}" class="party-filters js-filter-form" id="brokerFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="brokerSearch" class="sr-only">Search brokers</label>
                <svg class="filter-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8" />
                    <line x1="21" y1="21" x2="16.65" y2="16.65" />
                </svg>
                <input type="search" id="brokerSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Search name, code, mobile or city" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="applicableFilter" class="sr-only">Filter by scope</label>
                <select id="applicableFilter" name="applicable_on" class="filter-input js-auto-submit">
                    <option value="">All deal types</option>
                    <option value="both" @selected($applicableOn === 'both')>Both</option>
                    <option value="sales" @selected($applicableOn === 'sales')>Sales Only</option>
                    <option value="purchases" @selected($applicableOn === 'purchases')>Purchases Only</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="statusFilter" class="sr-only">Filter by status</label>
                <select id="statusFilter" name="status" class="filter-input js-auto-submit">
                    <option value="">All statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('brokers.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive broker-table-wrap">
            <table class="data-table party-table broker-table">
                <thead>
                    <tr>
                        <th scope="col">Broker Code</th>
                        <th scope="col">Broker Name</th>
                        <th scope="col">Scope</th>
                        <th scope="col">Default Rule</th>
                        <th scope="col">Mobile</th>
                        <th scope="col" class="text-right">Current Balance</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-actions text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($brokers as $broker)
                        @php $bal = (float) ($payables[$broker->id] ?? 0); @endphp
                        <tr>
                            <td><a href="{{ route('brokers.show', $broker) }}" class="record-code">{{ $broker->broker_code }}</a></td>
                            <td>
                                <span class="record-name">{{ $broker->broker_name }}</span>
                                @if ($broker->city)
                                    <span class="record-subtitle">{{ $broker->city }}</span>
                                @endif
                            </td>
                            <td><span class="type-badge type-badge--{{ $broker->applicable_on === 'sales' ? 'customer' : ($broker->applicable_on === 'purchases' ? 'supplier' : 'both') }}">{{ ucfirst($broker->applicable_on) }}</span></td>
                            <td class="numeric">
                                @if ((float) $broker->default_commission_rate > 0)
                                    {{ ucfirst(str_replace('_', ' ', $broker->commission_type)) }}
                                    · {{ number_format((float) $broker->default_commission_rate, 2) }}{{ $broker->commission_type === 'percent' ? '%' : '' }}
                                @else
                                    Per deal
                                @endif
                            </td>
                            <td class="numeric">{{ $broker->mobile }}</td>
                            <td class="text-right numeric" style="white-space: nowrap;">
                                <strong style="color: {{ $bal > 0.004 ? '#b91c1c' : ($bal < -0.004 ? '#1d4ed8' : '#334155') }};">
                                    {{ \App\Services\LedgerService::formatDrCr(-$bal) }}
                                </strong>
                            </td>
                            <td>
                                <span class="status-badge status-badge--{{ $broker->status }}">
                                    <span class="status-badge-dot" aria-hidden="true"></span>
                                    {{ ucfirst($broker->status) }}
                                </span>
                            </td>
                            <td class="text-right" style="white-space: nowrap;">
                                <details class="broker-action-menu" style="position: relative; display: inline-block; text-align: left;">
                                    <summary class="btn btn-sm btn-outline">
                                        Actions <span aria-hidden="true" style="font-size: 10px;">&#9662;</span>
                                    </summary>
                                    <div class="broker-action-dropdown">
                                        <a href="{{ route('brokers.show', $broker) }}" class="btn btn-sm btn-outline">View</a>
                                        <a href="{{ route('brokers.ledger.show', $broker) }}" class="btn btn-sm btn-outline">Ledger</a>
                                        <a href="{{ route('brokers.edit', $broker) }}" class="btn btn-sm btn-outline">Edit</a>
                                        <form id="delete-broker-{{ $broker->id }}" method="POST" action="{{ route('brokers.destroy', $broker) }}" style="margin: 0;">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button" class="btn btn-sm btn-danger js-delete-record"
                                                    style="background: transparent; color: #b91c1c;"
                                                    data-form="delete-broker-{{ $broker->id }}"
                                                    data-name="{{ $broker->broker_name }}">Delete</button>
                                        </form>
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No brokers found"
                                    :description="$hasFilters ? 'Try a different search term or reset the filters.' : 'Add your first broker to start tracking deal commissions and payouts.'"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="broker-mobile-list" aria-label="Brokers mobile list">
            @forelse ($brokers as $broker)
                @php $bal = (float) ($payables[$broker->id] ?? 0); @endphp
                <article class="broker-mobile-card">
                    <div class="broker-mobile-head">
                        <div>
                            <a href="{{ route('brokers.show', $broker) }}" class="record-code">{{ $broker->broker_code }}</a>
                            <div style="font-weight: 700; font-size: 0.88rem; color: #0f172a; margin-top: 2px;">{{ $broker->broker_name }}</div>
                            @if ($broker->city)
                                <div class="record-subtitle">{{ $broker->city }}</div>
                            @endif
                        </div>
                        <span class="status-badge status-badge--{{ $broker->status }}">
                            <span class="status-badge-dot" aria-hidden="true"></span>
                            {{ ucfirst($broker->status) }}
                        </span>
                    </div>
                    <dl class="broker-mobile-grid">
                        <div><dt>Scope</dt><dd>{{ ucfirst($broker->applicable_on) }}</dd></div>
                        <div><dt>Mobile</dt><dd class="numeric">{{ $broker->mobile ?: '—' }}</dd></div>
                        <div>
                            <dt>Default Rule</dt>
                            <dd>
                                @if ((float) $broker->default_commission_rate > 0)
                                    {{ ucfirst(str_replace('_', ' ', $broker->commission_type)) }} · {{ number_format((float) $broker->default_commission_rate, 2) }}{{ $broker->commission_type === 'percent' ? '%' : '' }}
                                @else
                                    Per deal
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt>Current Balance</dt>
                            <dd class="numeric" style="color: {{ $bal > 0.004 ? '#b91c1c' : ($bal < -0.004 ? '#1d4ed8' : '#334155') }};">
                                {{ \App\Services\LedgerService::formatDrCr(-$bal) }}
                            </dd>
                        </div>
                    </dl>
                    <div class="broker-mobile-actions">
                        <a href="{{ route('brokers.show', $broker) }}" class="btn btn-sm btn-outline">View</a>
                        <a href="{{ route('brokers.ledger.show', $broker) }}" class="btn btn-sm btn-outline">Ledger</a>
                        <a href="{{ route('brokers.edit', $broker) }}" class="btn btn-sm btn-outline">Edit</a>
                        <button type="button" class="btn btn-sm btn-danger js-delete-record"
                                data-form="delete-broker-{{ $broker->id }}"
                                data-name="{{ $broker->broker_name }}">Delete</button>
                    </div>
                </article>
            @empty
                <div class="table-empty-cell">No brokers found.</div>
            @endforelse
        </div>

        <div class="party-table-footer">
            {{ $brokers->links('brokers.partials.pagination') }}
        </div>
    </section>

    @include('brokers.partials.delete-modal')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/brokers.js') }}" defer></script>
@endpush
