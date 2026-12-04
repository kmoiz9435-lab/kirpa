<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Expense Voucher {{ $expense->expense_number }}</title>
    <style>
        body { font-family: Inter, system-ui, sans-serif; color: #0f172a; max-width: 800px; margin: 24px auto; padding: 0 16px; }
        .voucher { border: 1px solid #cbd5e1; border-radius: 10px; padding: 24px; }
        .voucher h1 { font-size: 1.4rem; margin: 0 0 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; }
        .num { text-align: right; }
        .no-print { margin-top: 16px; }
        @media print { @page { size: A4; margin: 14mm; } .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="voucher">
        <x-company.header />

        <h1 style="margin-top:14px;">Expense Voucher</h1>
        <p><strong>{{ $expense->expense_number }}</strong> · {{ $expense->expense_date?->format('d M Y') }} · <em>{{ $expense->status === 'cancelled' ? 'CANCELLED' : 'Recorded' }}</em></p>

        <table>
            <tr><td>Category</td><td class="num">{{ $expense->category?->name ?? '—' }}</td></tr>
            <tr><td>Title</td><td class="num">{{ $expense->title }}</td></tr>
            <tr><td>Payment Method</td><td class="num">{{ ucfirst($expense->payment_method) }}</td></tr>
            <tr><td>Cash/Bank Account</td><td class="num">{{ $expense->account?->account_name ?? '—' }}</td></tr>
            <tr><td>Reference Number</td><td class="num">{{ $expense->reference_number ?? '—' }}</td></tr>
            <tr><td>Created by</td><td class="num">{{ $expense->creator?->name ?? '—' }}</td></tr>
            <tr><td>Description</td><td class="num">{{ $expense->description ?? '—' }}</td></tr>
            <tr><td><strong>Amount</strong></td><td class="num"><strong>{{ number_format((float)$expense->amount, 2) }}</strong></td></tr>
        </table>
    </div>
    <div class="no-print"><button onclick="window.print()">Print / Save as PDF</button></div>
</body>
</html>
