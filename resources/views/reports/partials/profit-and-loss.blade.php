<div class="pnl">
    @if (! empty($pnl['incomplete']))
        <div class="report-flash report-flash-warning no-print">
            <strong>Profit &amp; Loss incomplete.</strong>
            <ul class="pnl-reasons">
                @foreach ($pnl['incomplete_reasons'] as $reason)
                    <li>{{ $reason }}</li>
                @endforeach
            </ul>
            <p>Profit figures are shown for transparency but may not reflect full costs/expenses. Sales revenue is reliable; COGS uses current weighted-average cost; operating expenses only include recorded expense records + non-expense-generated accounting entries. <strong>Periods with no recorded expenses are incomplete, not "no expenses."</strong></p>
        </div>
    @else
        <div class="report-flash report-flash-success no-print">Reliable cost and expense data available.</div>
    @endif

    <table class="data-table pnl-table">
        <tbody>
            <tr><td>Gross Sales</td><td class="text-right numeric">{{ number_format($pnl['gross_sales'] ?? $pnl['sales_revenue'], 2) }}</td></tr>
            @if (($pnl['sales_returns'] ?? 0) > 0)
                <tr><td>Less: Sales Returns</td><td class="text-right numeric">−{{ number_format($pnl['sales_returns'], 2) }}</td></tr>
            @endif
            <tr><td>Net Sales Revenue</td><td class="text-right numeric">{{ number_format($pnl['sales_revenue'], 2) }}</td></tr>
            <tr><td>Less: Cost of Goods Sold (COGS)</td><td class="text-right numeric">−{{ number_format($pnl['cost_of_goods_sold'], 2) }}</td></tr>
            <tr class="pnl-subtotal"><td><strong>Gross Profit</strong></td><td class="text-right numeric"><strong>{{ number_format($pnl['gross_profit'], 2) }}</strong></td></tr>
            <tr><td>Less: Operating Expenses</td><td class="text-right numeric">−{{ number_format($pnl['operating_expenses'], 2) }}</td></tr>
            @if (($pnl['broker_commissions'] ?? 0) != 0)
                <tr><td>Less: Broker Commissions</td><td class="text-right numeric">−{{ number_format($pnl['broker_commissions'], 2) }}</td></tr>
            @endif
            <tr class="pnl-total"><td><strong>Net Profit</strong></td><td class="text-right numeric"><strong>{{ number_format($pnl['net_profit'], 2) }}</strong></td></tr>
        </tbody>
    </table>

    <div class="pnl-meta no-print">
        <span class="badge {{ $pnl['cost_reliable'] ? 'badge-success' : 'badge-neutral' }}">Cost reliable: {{ $pnl['cost_reliable'] ? 'yes' : 'no' }}</span>
        <span class="badge {{ $pnl['expenses_tracked'] ? 'badge-success' : 'badge-neutral' }}">Expenses tracked: {{ $pnl['expenses_tracked'] ? 'yes' : 'no' }}</span>
        <span class="badge">Total recorded expenses: {{ number_format($pnl['total_expenses'] ?? $pnl['operating_expenses'], 2) }}</span>
        <span class="badge">Expense count: {{ $pnl['expense_count'] ?? 0 }}</span>
        <span class="badge">Broker commissions: {{ number_format($pnl['broker_commissions'] ?? 0, 2) }}</span>
    </div>

    @if (! empty($pnl['expense_category_breakdown']))
        <h3 class="pnl-notes-title" style="margin-top:14px;">Expense category-wise breakdown</h3>
        <table class="data-table pnl-table" style="max-width:560px;">
            <thead><tr><th>Category</th><th class="text-right">Count</th><th class="text-right">Amount</th></tr></thead>
            <tbody>
                @foreach ($pnl['expense_category_breakdown'] as $cat)
                    <tr><td>{{ $cat['category'] }}</td><td class="text-right numeric">{{ $cat['count'] }}</td><td class="text-right numeric">{{ number_format($cat['total'], 2) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="pnl-notes no-print">
        <h3 class="pnl-notes-title">Calculation notes</h3>
        <ul>
            <li><strong>Sales Revenue:</strong> confirmed sales grand total in period (discounts already applied), net of approved sales returns; cancelled invoices excluded. Returns are not counted twice.</li>
            <li><strong>Cost of Goods Sold:</strong> sold quantity × existing weighted-average cost (never sale price), net of inventory/COGS reversal on approved sales returns. Return journals are excluded from the operating-expense calculation.</li>
            <li><strong>Gross Profit:</strong> Sales Revenue − COGS.</li>
            <li><strong>Operating Expenses:</strong> actual <em>Expense Management</em> records (not cancelled, in period) + manual expense-account accounting entries; <strong>expense-generated journal entries excluded (no double counting)</strong>; purchase invoices are inventory, not P&amp;L; supplier payments are not expenses.</li>
            <li><strong>Broker Commissions:</strong> confirmed broker commissions and broker ledger adjustments in period; <strong>broker-generated journal entries excluded (no double counting)</strong>.</li>
            <li><strong>Net Profit:</strong> Gross Profit − Operating Expenses − Broker Commissions.</li>
            <li><strong>Historical accuracy:</strong> old sales/purchases/payments not modified; no historical expenses invented; periods without recorded expenses flagged incomplete.</li>
        </ul>
    </div>
</div>
