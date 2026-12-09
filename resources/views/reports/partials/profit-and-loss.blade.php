@php
    $revenue = (float) ($pnl['sales_revenue'] ?? 0);
    $grossSales = (float) ($pnl['gross_sales'] ?? $revenue);
    $salesReturns = (float) ($pnl['sales_returns'] ?? 0);
    $cogs = (float) ($pnl['cost_of_goods_sold'] ?? 0);
    $grossProfit = (float) ($pnl['gross_profit'] ?? 0);
    $operatingExpenses = (float) ($pnl['operating_expenses'] ?? 0);
    $brokerCommissions = (float) ($pnl['broker_commissions'] ?? 0);
    $netProfit = (float) ($pnl['net_profit'] ?? 0);
    $totalDeductions = round($operatingExpenses + $brokerCommissions, 2);
    $grossMargin = $revenue > 0 ? round(($grossProfit / $revenue) * 100, 1) : 0.0;
    $netMargin = $revenue > 0 ? round(($netProfit / $revenue) * 100, 1) : 0.0;
@endphp

<div class="pnl">
    <div class="summary-strip" aria-label="Profit and loss summary">
        <div class="summary-item">
            <span class="summary-label">Net Sales Revenue</span>
            <span class="summary-value">{{ number_format($revenue, 2) }}</span>
        </div>
        <div class="summary-item">
            <span class="summary-label">Cost of Goods Sold</span>
            <span class="summary-value">{{ number_format($cogs, 2) }}</span>
        </div>
        <div class="summary-item">
            <span class="summary-label">Gross Profit ({{ $grossMargin }}%)</span>
            <span class="summary-value">{{ number_format($grossProfit, 2) }}</span>
        </div>
        <div class="summary-item">
            <span class="summary-label">Expenses &amp; Commissions</span>
            <span class="summary-value">{{ number_format($totalDeductions, 2) }}</span>
        </div>
        <div class="summary-item">
            <span class="summary-label">{{ $netProfit >= 0 ? 'Net Profit' : 'Net Loss' }} ({{ $netMargin }}%)</span>
            <span class="summary-value" style="color: {{ $netProfit >= 0 ? '#15803d' : '#b91c1c' }};">
                {{ number_format($netProfit, 2) }}
            </span>
        </div>
    </div>

    <table class="data-table pnl-table">
        <thead>
            <tr>
                <th scope="col">Particulars</th>
                <th scope="col" class="text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Gross Sales</td>
                <td class="text-right numeric">{{ number_format($grossSales, 2) }}</td>
            </tr>
            @if ($salesReturns > 0)
                <tr>
                    <td>Less: Sales Returns</td>
                    <td class="text-right numeric">&minus;{{ number_format($salesReturns, 2) }}</td>
                </tr>
            @endif
            <tr>
                <td><strong>Net Sales Revenue</strong></td>
                <td class="text-right numeric"><strong>{{ number_format($revenue, 2) }}</strong></td>
            </tr>
            <tr>
                <td>Less: Cost of Goods Sold (COGS)</td>
                <td class="text-right numeric">&minus;{{ number_format($cogs, 2) }}</td>
            </tr>
            <tr class="pnl-subtotal">
                <td><strong>Gross Profit</strong></td>
                <td class="text-right numeric"><strong>{{ number_format($grossProfit, 2) }}</strong></td>
            </tr>
            <tr>
                <td>Less: Operating Expenses</td>
                <td class="text-right numeric">&minus;{{ number_format($operatingExpenses, 2) }}</td>
            </tr>
            @if ($brokerCommissions != 0)
                <tr>
                    <td>Less: Broker Commissions</td>
                    <td class="text-right numeric">&minus;{{ number_format($brokerCommissions, 2) }}</td>
                </tr>
            @endif
            <tr class="pnl-total">
                <td><strong>{{ $netProfit >= 0 ? 'Net Profit' : 'Net Loss' }}</strong></td>
                <td class="text-right numeric" style="color: {{ $netProfit >= 0 ? '#15803d' : '#b91c1c' }};">
                    <strong>{{ number_format($netProfit, 2) }}</strong>
                </td>
            </tr>
        </tbody>
    </table>

    @if (! empty($pnl['expense_category_breakdown']))
        <h3 class="pnl-notes-title" style="margin-top:18px;">Expense Breakdown</h3>
        <table class="data-table pnl-table" style="max-width:560px;">
            <thead>
                <tr>
                    <th scope="col">Category</th>
                    <th scope="col" class="text-right">Entries</th>
                    <th scope="col" class="text-right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($pnl['expense_category_breakdown'] as $cat)
                    <tr>
                        <td>{{ $cat['category'] }}</td>
                        <td class="text-right numeric">{{ $cat['count'] }}</td>
                        <td class="text-right numeric">{{ number_format($cat['total'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
