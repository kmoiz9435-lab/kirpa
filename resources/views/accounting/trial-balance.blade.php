@extends('layouts.admin')

@section('title', 'Trial Balance — ProWave Technologies')
@section('page_title', 'Accounting')
@section('page_subtitle', 'Trial Balance')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Trial Balance" subtitle="Debit and credit summary across Chart of Accounts and live sub-ledger totals.">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('reports.show', 'trial-balance') }}" class="btn btn-outline">Export / Report</a>
                <a href="{{ route('ledger.index') }}" class="btn btn-outline">Party Ledgers</a>
                <a href="{{ route('accounting.dashboard') }}" class="btn btn-outline">&larr; Accounting</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="accounting-kpi-grid" aria-label="Trial balance summary">
        <x-admin.kpi-card label="Debit Balance Total" :value="number_format($trial['total_debit_balance'], 2)" note="Sum of debit balances" tone="blue" />
        <x-admin.kpi-card label="Credit Balance Total" :value="number_format($trial['total_credit_balance'], 2)" note="Sum of credit balances" tone="indigo" />
        <x-admin.kpi-card label="Party Debit (Dr)" :value="number_format($ledgerTotals['receivables'], 2)" note="Live customer balances" tone="emerald" />
        <x-admin.kpi-card label="Party Credit (Cr)" :value="number_format($ledgerTotals['payables'], 2)" note="Live supplier balances" tone="rose" />
    </section>

    <section class="card ledger-card" aria-label="Chart of Accounts Trial Balance">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Chart of Accounts Trial Balance</h2>
                <p class="card-subtitle">
                    Status:
                    <span class="badge {{ $trial['balanced'] ? 'badge-subtle' : 'badge-pending' }}">
                        {{ $trial['balanced'] ? 'Balanced (Dr = Cr)' : 'Out of Balance' }}
                    </span>
                </p>
            </div>
        </div>

        <form method="GET" action="{{ route('accounting.trial-balance') }}" class="ledger-filters" role="search">
            <div class="filter-field">
                <label for="tbFrom" class="sr-only">From date</label>
                <input type="date" id="tbFrom" name="from" class="filter-input" value="{{ $from }}">
            </div>
            <div class="filter-field">
                <label for="tbTo" class="sr-only">To date</label>
                <input type="date" id="tbTo" name="to" class="filter-input" value="{{ $to }}">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('accounting.trial-balance') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table ledger-table">
                <thead>
                    <tr>
                        <th scope="col">Code</th>
                        <th scope="col">Account Name</th>
                        <th scope="col">Type</th>
                        <th scope="col" class="text-right">Total Debit</th>
                        <th scope="col" class="text-right">Total Credit</th>
                        <th scope="col" class="text-right">Debit Balance</th>
                        <th scope="col" class="text-right">Credit Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $groupedRows = $trial['rows']->groupBy(function ($row) {
                            $code = (string) $row['code'];
                            $name = strtolower((string) $row['name']);
                            $type = strtolower((string) $row['type']);

                            if ($type === 'asset' && (
                                str_starts_with($code, '10') ||
                                str_starts_with($code, '11') ||
                                str_contains($name, 'bank') ||
                                str_contains($name, 'cash') ||
                                str_contains($name, 'meezan') ||
                                str_contains($name, 'hbl') ||
                                str_contains($name, 'ubl') ||
                                str_contains($name, 'mcb') ||
                                str_contains($name, 'allied') ||
                                str_contains($name, 'alfalah')
                            )) {
                                return 'Cash & Banks';
                            }

                            return match ($type) {
                                'asset' => 'Assets & Receivables',
                                'liability' => 'Liabilities & Payables',
                                'equity' => 'Equity / Capital',
                                'income' => 'Income / Sales',
                                'expense' => 'Expenses & Purchases',
                                default => 'Other Accounts',
                            };
                        });

                        $groupOrder = [
                            'Cash & Banks',
                            'Assets & Receivables',
                            'Liabilities & Payables',
                            'Equity / Capital',
                            'Income / Sales',
                            'Expenses & Purchases',
                            'Other Accounts',
                        ];
                    @endphp

                    @forelse ($groupOrder as $groupName)
                        @if ($groupedRows->has($groupName))
                            @php
                                $items = $groupedRows->get($groupName)->sortBy('name');
                                $gDebit = (float) $items->sum('debit');
                                $gCredit = (float) $items->sum('credit');
                                $gDrBal = (float) $items->sum('debit_balance');
                                $gCrBal = (float) $items->sum('credit_balance');
                            @endphp
                            <tr style="background: #f1f5f9;">
                                <th colspan="7" style="padding: 8px 14px; font-size: 0.78rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #0f172a; text-align: left; border-top: 2px solid #cbd5e1;">
                                    {{ $groupName }}
                                    <span style="font-weight: 500; color: #64748b; text-transform: none; margin-left: 6px;">({{ $items->count() }} {{ $items->count() === 1 ? 'account' : 'accounts' }})</span>
                                </th>
                            </tr>
                            @foreach ($items as $row)
                                <tr>
                                    <td><code class="record-code">{{ $row['code'] }}</code></td>
                                    <td>
                                        <a href="{{ route('accounting.general-ledger', ['chart_account_id' => $row['account']->id]) }}" class="record-name">
                                            {{ $row['name'] }}
                                        </a>
                                    </td>
                                    <td>{{ $row['type'] }}</td>
                                    <td class="text-right numeric">{{ number_format($row['debit'], 2) }}</td>
                                    <td class="text-right numeric">{{ number_format($row['credit'], 2) }}</td>
                                    <td class="text-right numeric"><strong>{{ $row['debit_balance'] > 0 ? number_format($row['debit_balance'], 2) : '—' }}</strong></td>
                                    <td class="text-right numeric"><strong>{{ $row['credit_balance'] > 0 ? number_format($row['credit_balance'], 2) : '—' }}</strong></td>
                                </tr>
                            @endforeach
                            <tr style="background: #f8fafc;">
                                <td colspan="3" class="text-right" style="font-size: 0.78rem; font-weight: 600; color: #475569;">{{ $groupName }} Subtotal</td>
                                <td class="text-right numeric" style="font-size: 0.78rem; font-weight: 600; color: #334155;">{{ number_format($gDebit, 2) }}</td>
                                <td class="text-right numeric" style="font-size: 0.78rem; font-weight: 600; color: #334155;">{{ number_format($gCredit, 2) }}</td>
                                <td class="text-right numeric" style="font-size: 0.78rem; font-weight: 700; color: #0f172a;">{{ $gDrBal > 0 ? number_format($gDrBal, 2) : '—' }}</td>
                                <td class="text-right numeric" style="font-size: 0.78rem; font-weight: 700; color: #0f172a;">{{ $gCrBal > 0 ? number_format($gCrBal, 2) : '—' }}</td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="7" class="table-empty-cell">No accounts found.</td></tr>
                    @endforelse
                </tbody>
                @if ($trial['rows']->isNotEmpty())
                    <tfoot>
                        <tr>
                            <th colspan="3" class="text-right">Totals</th>
                            <th class="text-right numeric">{{ number_format($trial['total_debit'], 2) }}</th>
                            <th class="text-right numeric">{{ number_format($trial['total_credit'], 2) }}</th>
                            <th class="text-right numeric">{{ number_format($trial['total_debit_balance'], 2) }}</th>
                            <th class="text-right numeric">{{ number_format($trial['total_credit_balance'], 2) }}</th>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </section>
@endsection
