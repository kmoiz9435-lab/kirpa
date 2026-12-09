<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Broker Payout Voucher {{ $payment->transaction_number }}</title>
    <style>
        body { font-family: Inter, system-ui, sans-serif; color: #0f172a; max-width: 800px; margin: 24px auto; padding: 0 16px; }
        .voucher { border: 1px solid #cbd5e1; border-radius: 10px; padding: 24px; }
        .voucher h1 { font-size: 1.35rem; margin: 14px 0 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; text-align: left; }
        .num { text-align: right; }
        .no-print { margin-top: 16px; }
        @media print { @page { size: A4; margin: 14mm; } .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="voucher">
        <x-company.header />

        <h1>Broker Commission Payout Voucher</h1>
        <p><strong>{{ $payment->transaction_number }}</strong> · {{ $payment->payment_date?->format('d M Y') }} · <em>{{ strtoupper($payment->status) }}</em></p>

        <table>
            <tr><td>Broker</td><td class="num">{{ $payment->broker?->broker_name }} ({{ $payment->broker?->broker_code }})</td></tr>
            <tr><td>Payment Method</td><td class="num">{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</td></tr>
            <tr><td>Cash / Bank Account</td><td class="num">{{ $payment->account?->account_name ?? '—' }}</td></tr>
            <tr><td>Reference</td><td class="num">{{ $payment->reference ?: '—' }}</td></tr>
            <tr><td>Notes</td><td class="num">{{ $payment->notes ?: '—' }}</td></tr>
            <tr><td><strong>Total Paid</strong></td><td class="num"><strong>{{ number_format((float) $payment->amount, 2) }}</strong></td></tr>
        </table>

        <h3 style="margin-top:20px;font-size:1rem;">Allocations</h3>
        <table>
            <thead><tr><th>Type</th><th>Commission #</th><th class="num">Amount</th></tr></thead>
            <tbody>
                @foreach ($payment->allocations as $alloc)
                    <tr>
                        <td>{{ ucfirst($alloc->allocation_type) }}</td>
                        <td>{{ $alloc->commission?->commission_number ?? 'Opening Payable' }}</td>
                        <td class="num">{{ number_format((float) $alloc->amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="no-print"><button onclick="window.print()">Print / Save as PDF</button></div>
</body>
</html>
