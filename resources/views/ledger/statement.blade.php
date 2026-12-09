<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Statement {{ $party->party_name }} — TradeAxis BMS</title>
    <link rel="stylesheet" href="{{ asset('assets/css/ledger-statement.css') }}">
</head>
<body>
    <div class="statement-controls no-print">
        <form method="GET" action="{{ route('ledger.statement', $party) }}" class="statement-form">
            <select name="party_id" class="statement-input" aria-label="Select party">
                @foreach ($allParties ?? [] as $optionParty)
                    <option value="{{ $optionParty->id }}" @selected($optionParty->id === $party->id)>
                        {{ $optionParty->party_name }} ({{ $optionParty->party_code }})
                    </option>
                @endforeach
            </select>
            @if (count($books) > 1)
                <select name="book" class="statement-input" aria-label="Select book">
                    @foreach ($books as $option)
                        <option value="{{ $option }}" @selected($book === $option)>{{ $option === 'all' ? 'All (Combined)' : ucfirst($option) }}</option>
                    @endforeach
                </select>
            @endif
            <input type="date" name="from" class="statement-input" value="{{ $from }}" aria-label="From date">
            <input type="date" name="to" class="statement-input" value="{{ $to }}" aria-label="To date">
            <button type="submit" class="statement-button">Apply</button>
            <button type="button" class="statement-button" onclick="window.print()">Print / Save as PDF</button>
            <a class="statement-button statement-button--link" href="{{ route('ledger.export', array_merge(['party' => $party], array_filter(['book' => $book, 'from' => $from, 'to' => $to]))) }}">Export CSV</a>
            <a class="statement-button statement-button--link" href="{{ route('ledger.show', $party) }}">Back to ledger</a>
        </form>
    </div>

    <div class="statement-sheet">
        <header class="statement-header">
            <div class="statement-brand">
                <div class="statement-mark">TA</div>
                <div>
                    <h1>TradeAxis</h1>
                    <p>Business Management System</p>
                    <p class="statement-muted">Company name, address and tax details — configure in Settings</p>
                </div>
            </div>
            <div class="statement-title">
                <h2>Party Statement</h2>
                <p>{{ $statement['book'] === 'all' ? 'Combined (Sale & Purchase) ledger' : ucfirst($statement['book']).' ledger' }}</p>
                <p>{{ $from }} to {{ $to }}</p>
            </div>
        </header>

        <section class="statement-party">
            <div>
                <h3>Party</h3>
                <p><strong>{{ $party->party_name }}</strong></p>
                <p>{{ $party->party_code }} · {{ ucfirst($party->party_type) }}</p>
                @if ($party->mobile)
                    <p>Mobile: {{ $party->mobile }}</p>
                @endif
                @if ($party->email)
                    <p>Email: {{ $party->email }}</p>
                @endif
                @if ($party->address)
                    <p>{{ $party->address }}</p>
                @endif
                @if ($party->city)
                    <p>{{ $party->city }}</p>
                @endif
            </div>
            <div class="statement-balances">
                <p><span>Opening balance</span><strong>{{ number_format($statement['opening'], 2) }}</strong></p>
                <p><span>Total debit</span><strong>{{ number_format($statement['total_debit'], 2) }}</strong></p>
                <p><span>Total credit</span><strong>{{ number_format($statement['total_credit'], 2) }}</strong></p>
                <p><span>Returns adjusted in period</span><strong>{{ number_format(collect($statement['rows'])->where('type', 'sale_return')->sum('credit') + collect($statement['rows'])->where('type', 'purchase_return')->sum('debit'), 2) }}</strong></p>
                <p class="statement-closing"><span>Closing balance</span><strong>{{ number_format($statement['closing'], 2) }}</strong></p>
            </div>
        </section>

        <table class="statement-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Transaction ID</th>
                    <th>Description</th>
                    <th class="num">Debit</th>
                    <th class="num">Credit</th>
                    <th class="num">Balance</th>
                    <th>Reference</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($statement['rows'] as $row)
                    <tr>
                        <td>{{ $row['date'] }}</td>
                        <td>{{ $row['transaction_id'] }}</td>
                        <td>{{ $row['description'] }}</td>
                        <td class="num">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '—' }}</td>
                        <td class="num">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '—' }}</td>
                        <td class="num">{{ number_format($row['running_balance'], 2) }}</td>
                        <td>{{ $row['reference'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="statement-empty">No transactions in this period.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="statement-closing">
                    <td colspan="3"><strong>Net Balance ({{ $statement['closing'] > 0 ? 'Receivable' : ($statement['closing'] < 0 ? 'Payable' : 'Settled') }})</strong></td>
                    <td class="num"><strong>{{ number_format($statement['total_debit'], 2) }}</strong></td>
                    <td class="num"><strong>{{ number_format($statement['total_credit'], 2) }}</strong></td>
                    <td class="num"><strong>{{ number_format($statement['closing'], 2) }}</strong></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>

        <footer class="statement-footer">
            <p>Generated by TradeAxis Business Management System · {{ now()->format('d M Y H:i') }}</p>
        </footer>
    </div>
</body>
</html>
