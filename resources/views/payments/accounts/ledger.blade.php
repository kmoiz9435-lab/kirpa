@extends('layouts.admin')

@section('title', $account->name . ' — Account Ledger')
@section('page-title', $account->name . ' — Account Ledger')
@section('page-subtitle', ucfirst($account->type) . ($account->bank_name ? ' · ' . $account->bank_name : ''))

@section('content')
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; gap:12px; flex-wrap:wrap;">
        <a href="{{ route('payments.accounts.index') }}"
           style="display:inline-flex; align-items:center; gap:6px; background:#fff; border:1px solid #cbd5e1; color:#0f172a; padding:7px 14px; border-radius:8px; font-size:13px; font-weight:600; text-decoration:none; box-shadow:0 1px 2px rgba(15,23,42,0.06);">&larr; Back to Accounts</a>

        <form method="GET" action="{{ route('payments.accounts.ledger', $account) }}" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
            <input type="date" name="from" value="{{ $from }}" class="form-control" style="width:auto;">
            <input type="date" name="to" value="{{ $to }}" class="form-control" style="width:auto;">
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            @if ($from || $to)
                <a href="{{ route('payments.accounts.ledger', $account) }}" class="btn btn-outline btn-sm">Reset</a>
            @endif
        </form>
    </div>

    <div style="display:grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap:12px; margin-bottom:16px;">
        <div class="card"><div class="card-body">
            <div style="font-size:12px; color:#64748b;">Opening Balance</div>
            <div style="font-size:18px; font-weight:700;">{{ number_format((float) $account->opening_balance, 2) }}</div>
        </div></div>
        <div class="card"><div class="card-body">
            <div style="font-size:12px; color:#64748b;">Total In (Receipts)</div>
            <div style="font-size:18px; font-weight:700; color:#15803d;">{{ number_format($totalIn, 2) }}</div>
        </div></div>
        <div class="card"><div class="card-body">
            <div style="font-size:12px; color:#64748b;">Total Out (Payments)</div>
            <div style="font-size:18px; font-weight:700; color:#b91c1c;">{{ number_format($totalOut, 2) }}</div>
        </div></div>
        <div class="card"><div class="card-body">
            <div style="font-size:12px; color:#64748b;">Closing Balance</div>
            <div style="font-size:18px; font-weight:700; color:#1d4ed8;">{{ number_format($closingBalance, 2) }}</div>
        </div></div>
    </div>

    <section class="card">
        <div class="table-responsive">
            <table class="acct-ledger-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Reference</th>
                        <th>Type</th>
                        <th>Party / Broker</th>
                        <th>Notes</th>
                        <th class="text-right">In (+)</th>
                        <th class="text-right">Out (-)</th>
                        <th class="text-right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="numeric">{{ $row['date'] }}</td>
                            <td><span class="record-code">{{ $row['ref'] }}</span></td>
                            <td>{{ $row['type'] }}</td>
                            <td>{{ $row['party'] }}</td>
                            <td>{{ $row['notes'] ?: '—' }}</td>
                            <td class="text-right numeric" style="color:#15803d; font-weight:600;">{{ $row['in'] > 0 ? number_format($row['in'], 2) : '—' }}</td>
                            <td class="text-right numeric" style="color:#b91c1c; font-weight:600;">{{ $row['out'] > 0 ? number_format($row['out'], 2) : '—' }}</td>
                            <td class="text-right numeric"><strong>{{ number_format($row['balance'], 2) }}</strong></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" style="text-align:center; padding:32px; color:#64748b;">No transactions found for this account.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <style>
        .acct-ledger-table {
            width: 100%;
            border-collapse: collapse;
        }
        .acct-ledger-table thead th {
            background: #f8fafc;
            color: #64748b;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 12px 18px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            white-space: nowrap;
        }
        .acct-ledger-table tbody td {
            padding: 14px 18px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 14px;
            color: #0f172a;
            vertical-align: middle;
            white-space: nowrap;
        }
        .acct-ledger-table tbody tr:hover {
            background: #f8fafc;
        }
        .acct-ledger-table th.text-right,
        .acct-ledger-table td.text-right {
            text-align: right;
        }
    </style>
@endsection
