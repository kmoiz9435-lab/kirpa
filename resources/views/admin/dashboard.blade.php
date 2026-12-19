@extends('layouts.admin')

@section('title', 'Dashboard — ProWave Technologies')
@section('page_title', 'Dashboard')
@section('page_subtitle', 'ProWave Technologies Executive Overview')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/todos.css') }}?v={{ filemtime(public_path('assets/css/todos.css')) }}">
@endpush

@section('content')
    <x-admin.page-header
        title="Business Dashboard"
        subtitle="A live view of sales, purchasing, inventory and party balances."
    >
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('sales.create') }}" class="btn btn-primary">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19" /><line x1="5" y1="12" x2="19" y2="12" /></svg>
                    <span>New Sale</span>
                </a>
                <a href="{{ route('purchases.create') }}" class="btn btn-outline">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z" /><path d="M3 6h18" /><path d="M16 10a2 2 0 0 1-4 0" /></svg>
                    <span>New Purchase</span>
                </a>
                <a href="{{ route('products.create') }}" class="btn btn-outline">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" /><path d="m3.3 7 8.7 5 8.7-5" /><path d="M12 22V12" /></svg>
                    <span>Add Product</span>
                </a>
                <a href="{{ route('parties.create') }}" class="btn btn-outline">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" /><circle cx="8.5" cy="7" r="4" /><line x1="20" y1="8" x2="20" y2="14" /><line x1="23" y1="11" x2="17" y2="11" /></svg>
                    <span>Add Party</span>
                </a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    {{-- Period selector --}}
    <section class="filter-toolbar" aria-label="Dashboard date filters">
        <div class="filter-toolbar-left">
            <span class="filter-label">Period:</span>
            <div class="filter-pills" role="group" aria-label="Preset date filters">
                <button type="button" class="filter-pill" data-filter-preset="today" aria-pressed="false">Today</button>
                <button type="button" class="filter-pill" data-filter-preset="week" aria-pressed="false">This Week</button>
                <button type="button" class="filter-pill is-active" data-filter-preset="month" aria-pressed="true">This Month</button>
                <button type="button" class="filter-pill" data-filter-preset="custom" aria-pressed="false">Custom Date Range</button>
            </div>
        </div>
        <div class="filter-toolbar-right">
            <form class="custom-date-form" id="customDateForm" hidden>
                <label class="date-field"><span class="sr-only">From date</span><input type="date" id="filterDateFrom" class="date-input" aria-label="From date"></label>
                <span class="date-separator" aria-hidden="true">to</span>
                <label class="date-field"><span class="sr-only">To date</span><input type="date" id="filterDateTo" class="date-input" aria-label="To date"></label>
                <button type="submit" class="btn btn-sm btn-primary">Apply</button>
            </form>
            <span class="filter-status-badge" id="filterStatusBadge">
                <span class="filter-status-dot" aria-hidden="true"></span>
                <span id="filterStatusText">Showing: This Month</span>
            </span>
        </div>
    </section>

    {{-- KPI cards --}}
    <section class="dashboard-section" aria-label="Key business summary">
        <div class="kpi-grid kpi-grid--eight">
            @foreach ($kpis as $kpi)
                <article class="kpi-card kpi-card--v2 kpi-card--{{ $kpi['key'] }}">
                    <div class="kpi-card-top">
                        <div class="kpi-card-heading">
                            <span class="kpi-label">{{ $kpi['label'] }}</span>
                            <span class="kpi-value">{{ $kpi['value'] }}</span>
                        </div>
                        <span class="kpi-icon kpi-icon--{{ $kpi['key'] === 'sales' ? 'blue' : ($kpi['key'] === 'purchases' ? 'indigo' : ($kpi['key'] === 'customers' ? 'sky' : ($kpi['key'] === 'suppliers' ? 'slate' : ($kpi['key'] === 'products' ? 'amber' : ($kpi['key'] === 'stock_value' ? 'emerald' : ($kpi['key'] === 'receivables' ? 'blue' : 'rose')))))) }}" aria-hidden="true">
                            @switch($kpi['key'])
                                @case('sales')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 7 13.5 15.5 8.5 10.5 2 17" /><polyline points="16 7 22 7 22 13" /></svg>@break
                                @case('purchases')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z" /><path d="M3 6h18" /></svg>@break
                                @case('customers')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" /><circle cx="9" cy="7" r="4" /></svg>@break
                                @case('suppliers')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18" /><path d="M5 21V7l8-4v18" /><path d="M19 21V11l-6-4" /></svg>@break
                                @case('products')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" /><path d="m3.3 7 8.7 5 8.7-5" /></svg>@break
                                @case('stock_value')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3" /><path d="M3 5v14a9 3 0 0 0 18 0V5" /></svg>@break
                                @case('receivables')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20" /><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" /></svg>@break
                                @default<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2" /><line x1="2" y1="10" x2="22" y2="10" /></svg>
                            @endswitch
                        </span>
                    </div>
                    <div class="kpi-card-bottom">
                        <span class="kpi-note">{{ $kpi['note'] }}</span>
                        <span class="kpi-status-pill">{{ $kpi['status'] }}</span>
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    {{-- Analytics + stock --}}
    <section class="dashboard-section analytics-grid" aria-label="Sales, purchase and stock analytics">
        <section class="card analytics-card" aria-label="Sales and purchase overview">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Sales &amp; Purchase Overview</h2>
                    <p class="card-subtitle">Revenue and spending trends from confirmed invoices.</p>
                </div>
                <div class="card-actions">
                    <div class="chart-controls">
                        <div class="chart-legend" aria-label="Chart legend">
                            <button type="button" class="legend-item" data-series="sales" aria-pressed="true"><span class="legend-swatch legend-swatch--sales" aria-hidden="true"></span>Sales</button>
                            <button type="button" class="legend-item" data-series="purchases" aria-pressed="true"><span class="legend-swatch legend-swatch--purchases" aria-hidden="true"></span>Purchases</button>
                        </div>
                        <div class="segmented-switch" role="group" aria-label="Chart granularity">
                            <button type="button" class="segmented-btn is-active" data-chart-mode="daily" aria-pressed="true">Daily</button>
                            <button type="button" class="segmented-btn" data-chart-mode="monthly" aria-pressed="false">Monthly</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="overview-summary-strip">
                <div class="overview-summary-item">
                    <span class="overview-summary-label">Daily Sales Summary</span>
                    <span class="overview-summary-value">{{ number_format($overview['today_sales'], 2) }}</span>
                    <span class="overview-summary-meta">Today's confirmed invoices</span>
                </div>
                <div class="overview-summary-item">
                    <span class="overview-summary-label">Monthly Sales Summary</span>
                    <span class="overview-summary-value">{{ number_format($overview['month_sales'], 2) }}</span>
                    <span class="overview-summary-meta">This month to date</span>
                </div>
                <div class="overview-summary-item">
                    <span class="overview-summary-label">Purchase Overview</span>
                    <span class="overview-summary-value">{{ number_format($overview['month_purchases'], 2) }}</span>
                    <span class="overview-summary-meta">This month to date</span>
                </div>
            </div>

            <div class="erp-chart" id="salesPurchaseChart" aria-label="Sales and purchase overview chart">
                <div class="erp-chart-body">
                    <div class="erp-chart-yaxis" id="chartYAxis" aria-hidden="true"></div>
                    <div class="erp-chart-canvas">
                        <div class="erp-chart-gridlines" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>
                        <div class="erp-chart-columns" id="chartColumns"></div>
                        <div class="chart-tooltip" id="chartTooltip" role="status" aria-live="polite" hidden></div>
                        <div class="erp-chart-empty-banner" id="chartEmptyBanner" hidden>
                            <span class="empty-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18" /><path d="M7 15l4-5 3 3 5-7" /></svg>
                            </span>
                            <p>No sales or purchases recorded for <strong id="chartRangeLabel">This Month</strong> yet.</p>
                            <span>Confirmed invoices will appear here automatically — no sample figures are shown.</span>
                        </div>
                    </div>
                </div>
                <div class="erp-chart-footer">
                    <span class="chart-hover-readout" id="chartHoverReadout">Hover or focus a point to inspect exact figures.</span>
                    <span class="chart-mode-caption" id="chartModeCaption">View: Daily breakdown</span>
                </div>
            </div>
            <script type="application/json" id="dashboardChartData">@json($chart)</script>
        </section>

        <section class="card stock-overview-card" aria-label="Stock overview">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">Stock Overview</h2>
                    <p class="card-subtitle">Catalogue health at a glance.</p>
                </div>
                <div class="card-actions"><a href="{{ route('stock.current') }}" class="card-link">View stock</a></div>
            </div>
            <div class="card-body">
                <div class="stock-health-box">
                    <div class="stock-health-header">
                        <span class="stock-health-title">Inventory Distribution</span>
                        <span class="badge badge-subtle">Live</span>
                    </div>
                    @php
                        $totalProducts = max(1, (int) $stockCounts['products']);
                        $available = max(0, (int) $stockCounts['products'] - (int) $stockCounts['low'] - (int) $stockCounts['out']);
                        $availablePct = round($available / $totalProducts * 100);
                        $lowPct = round(((int) $stockCounts['low']) / $totalProducts * 100);
                        $outPct = max(0, 100 - $availablePct - $lowPct);
                    @endphp
                    <div class="stock-health-bar" role="img" aria-label="Stock distribution: {{ $available }} available, {{ $stockCounts['low'] }} low, {{ $stockCounts['out'] }} out of stock">
                        <span class="stock-segment stock-segment--available" style="width: {{ $availablePct }}%"></span>
                        <span class="stock-segment stock-segment--low" style="width: {{ $lowPct }}%"></span>
                        <span class="stock-segment stock-segment--out" style="width: {{ $outPct }}%"></span>
                    </div>
                    <div class="stock-health-legend">
                        <span class="legend-item"><span class="legend-swatch legend-swatch--available"></span>Available</span>
                        <span class="legend-item"><span class="legend-swatch legend-swatch--low"></span>Low Stock</span>
                        <span class="legend-item"><span class="legend-swatch legend-swatch--out"></span>Out of Stock</span>
                    </div>
                </div>

                <div class="stock-metrics-list">
                    <div class="stock-metric-row"><div class="stock-metric-left"><span class="stock-dot stock-dot--blue" aria-hidden="true"></span><div><span class="stock-metric-name">Total Products</span><span class="stock-metric-sub">Registered catalogue items</span></div></div><span class="stock-metric-val">{{ $stockCounts['products'] }}</span></div>
                    <div class="stock-metric-row"><div class="stock-metric-left"><span class="stock-dot stock-dot--emerald" aria-hidden="true"></span><div><span class="stock-metric-name">Available Stock</span><span class="stock-metric-sub">Healthy inventory items</span></div></div><span class="stock-metric-val">{{ $available }}</span></div>
                    <div class="stock-metric-row"><div class="stock-metric-left"><span class="stock-dot stock-dot--amber" aria-hidden="true"></span><div><span class="stock-metric-name">Low Stock Products</span><span class="stock-metric-sub">At or below reorder level</span></div></div><span class="stock-metric-val">{{ $stockCounts['low'] }}</span></div>
                    <div class="stock-metric-row"><div class="stock-metric-left"><span class="stock-dot stock-dot--rose" aria-hidden="true"></span><div><span class="stock-metric-name">Out of Stock Products</span><span class="stock-metric-sub">Zero on-hand quantity</span></div></div><span class="stock-metric-val">{{ $stockCounts['out'] }}</span></div>
                </div>

                <div class="stock-footnote">
                    <span>On hand</span>
                    <strong>{{ number_format((float) $stockCounts['units'], 3) }} units</strong>
                    <span>&middot;</span>
                    <span>Today in {{ number_format($overview['today_in'], 3) }} / out {{ number_format($overview['today_out'], 3) }}</span>
                </div>
            </div>
        </section>
    </section>

    {{-- Payment reminders (credit days / due date alerts) --}}
    @if (!empty($paymentReminders['total_count']))
        <section class="dashboard-section" aria-label="Payment due reminders">
            <section class="card">
                <div class="card-header">
                    <div class="card-header-text">
                        <h2 class="card-title">Payment Reminders</h2>
                        <p class="card-subtitle">
                            {{ $paymentReminders['urgent_count'] }} due/overdue &middot;
                            Payable due: {{ number_format((float) $paymentReminders['payable_total'], 2) }} &middot;
                            Receivable due: {{ number_format((float) $paymentReminders['receivable_total'], 2) }}
                        </p>
                    </div>
                    <div class="card-actions">
                        <a href="{{ route('payments.outgoing.create') }}" class="card-link">Make payment</a>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="data-table compact-table">
                        <thead>
                            <tr>
                                <th scope="col">Reminder</th>
                                <th scope="col">Invoice</th>
                                <th scope="col">Party</th>
                                <th scope="col">Due Date</th>
                                <th scope="col" class="text-right">Due Amount</th>
                                <th scope="col">Status</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($paymentReminders['items'] as $rem)
                                <tr>
                                    <td><span class="type-badge type-badge--{{ $rem['type'] === 'receivable' ? 'in' : 'out' }}">{{ $rem['type'] === 'payable' ? 'Payable' : 'Receivable' }}</span></td>
                                    <td><a href="{{ $rem['invoice_url'] }}" class="record-code">{{ $rem['invoice_number'] }}</a></td>
                                    <td>{{ $rem['party_name'] }}</td>
                                    <td class="numeric">{{ $rem['due_date_label'] }}</td>
                                    <td class="text-right numeric"><strong>{{ number_format((float) $rem['due_amount'], 2) }}</strong></td>
                                    <td>
                                        <span class="stock-badge stock-badge--{{ $rem['status'] === 'overdue' ? 'out' : ($rem['status'] === 'due_today' ? 'low' : 'in') }}">
                                            {{ $rem['badge'] }}
                                        </span>
                                    </td>
                                    <td><a href="{{ $rem['action_url'] }}" class="btn btn-outline btn-sm">{{ $rem['action_label'] }}</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </section>
    @endif

    {{-- Recent invoices --}}
    <section class="dashboard-section transactions-grid" aria-label="Recent transactions">
        <section class="card" aria-label="Recent sales">
            <div class="card-header">
                <div class="card-header-text"><h2 class="card-title">Recent Sales</h2><p class="card-subtitle">Latest customer invoices.</p></div>
                <div class="card-actions"><a href="{{ route('sales.index') }}" class="card-link">View all</a></div>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead><tr><th scope="col">Invoice Number</th><th scope="col">Party Name</th><th scope="col">Date</th><th scope="col" class="text-right">Amount</th><th scope="col">Payment Status</th></tr></thead>
                    <tbody>
                        @forelse ($recentSales as $sale)
                            <tr>
                                <td><a href="{{ route('sales.show', $sale) }}" class="record-code">{{ $sale->invoice_number }}</a></td>
                                <td>{{ $sale->party?->party_name ?? '—' }}</td>
                                <td class="numeric">{{ $sale->sale_date?->format('d M Y') }}</td>
                                <td class="text-right numeric">{{ number_format((float) $sale->grand_total, 2) }}</td>
                                <td><span class="pay-badge pay-badge--{{ $sale->payment_status }}">{{ ucfirst($sale->payment_status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="table-empty-cell"><x-admin.empty-state title="No sales invoices yet" description="Confirmed customer invoices will appear here automatically." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card" aria-label="Recent purchases">
            <div class="card-header">
                <div class="card-header-text"><h2 class="card-title">Recent Purchases</h2><p class="card-subtitle">Latest supplier bills.</p></div>
                <div class="card-actions"><a href="{{ route('purchases.index') }}" class="card-link">View all</a></div>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead><tr><th scope="col">Invoice Number</th><th scope="col">Party Name</th><th scope="col">Date</th><th scope="col" class="text-right">Amount</th><th scope="col">Payment Status</th></tr></thead>
                    <tbody>
                        @forelse ($recentPurchases as $purchase)
                            <tr>
                                <td><a href="{{ route('purchases.show', $purchase) }}" class="record-code">{{ $purchase->invoice_number }}</a></td>
                                <td>{{ $purchase->party?->party_name ?? '—' }}</td>
                                <td class="numeric">{{ $purchase->purchase_date?->format('d M Y') }}</td>
                                <td class="text-right numeric">{{ number_format((float) $purchase->grand_total, 2) }}</td>
                                <td><span class="pay-badge pay-badge--{{ $purchase->payment_status }}">{{ ucfirst($purchase->payment_status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="table-empty-cell"><x-admin.empty-state title="No purchase bills yet" description="Confirmed supplier invoices will appear here automatically." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </section>

    {{-- Insight cards --}}
    <section class="dashboard-section insight-grid" aria-label="Inventory, payments and top products">
        <section class="card" aria-label="Low stock products">
            <div class="card-header">
                <div class="card-header-text"><h2 class="card-title">Low Stock Products</h2><p class="card-subtitle">Reorder attention needed.</p></div>
                <div class="card-actions"><a href="{{ route('stock.current', ['status' => 'low']) }}" class="card-link">View all</a></div>
            </div>
            <div class="table-responsive">
                <table class="data-table compact-table">
                    <thead><tr><th scope="col">Product</th><th scope="col" class="text-right">On Hand</th><th scope="col" class="text-right">Minimum</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @forelse ($alerts as $alert)
                            <tr>
                                <td><span class="record-name">{{ $alert['product']->product_name }}</span><span class="record-subtitle">{{ $alert['product']->sku }}</span></td>
                                <td class="text-right numeric">{{ number_format($alert['quantity'], 3) }}</td>
                                <td class="text-right numeric">{{ number_format((float) $alert['product']->minimum_stock, 3) }}</td>
                                <td><span class="stock-badge stock-badge--{{ $alert['status'] }}">{{ ucfirst($alert['status']) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="table-empty-cell"><x-admin.empty-state title="All stock levels healthy" description="No product is at or below its minimum level." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card" aria-label="Recent payments">
            <div class="card-header">
                <div class="card-header-text"><h2 class="card-title">Recent Payments</h2><p class="card-subtitle">Latest receipts and supplier payments.</p></div>
                <div class="card-actions"><a href="{{ route('payments.history') }}" class="card-link">View all</a></div>
            </div>
            <div class="table-responsive">
                <table class="data-table compact-table">
                    <thead><tr><th scope="col">Number</th><th scope="col">Party</th><th scope="col" class="text-right">Amount</th><th scope="col">Type</th></tr></thead>
                    <tbody>
                        @forelse ($recentPayments as $payment)
                            <tr>
                                <td><code class="record-code">{{ $payment['number'] }}</code></td>
                                <td>{{ $payment['party'] }}</td>
                                <td class="text-right numeric">{{ number_format($payment['amount'], 2) }}</td>
                                <td><span class="type-badge type-badge--{{ $payment['type'] === 'Received' ? 'in' : 'out' }}">{{ $payment['type'] }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="table-empty-cell"><x-admin.empty-state title="No payments recorded" description="Receipts and supplier payments will appear here." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card" aria-label="Top selling products">
            <div class="card-header">
                <div class="card-header-text"><h2 class="card-title">Top Selling Products</h2><p class="card-subtitle">Ranked by units sold on confirmed sales.</p></div>
                <div class="card-actions"><a href="{{ route('reports.index') }}" class="card-link">Reports</a></div>
            </div>
            <div class="table-responsive">
                <table class="data-table compact-table">
                    <thead><tr><th scope="col">#</th><th scope="col">Product</th><th scope="col" class="text-right">Units</th><th scope="col" class="text-right">Revenue</th></tr></thead>
                    <tbody>
                        @forelse ($topProducts as $index => $item)
                            <tr>
                                <td class="numeric">{{ $index + 1 }}</td>
                                <td><span class="record-name">{{ $item->product_name }}</span><span class="record-subtitle">{{ $item->sku }}</span></td>
                                <td class="text-right numeric">{{ number_format((float) $item->units_sold, 3) }}</td>
                                <td class="text-right numeric">{{ number_format((float) $item->revenue, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="table-empty-cell"><x-admin.empty-state title="No sales data yet" description="Best sellers will appear after sales are recorded." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </section>

    {{-- Quick To-Do List --}}
    <section class="dashboard-section" aria-label="To-Do List">
        <section class="card">
            <div class="card-header">
                <div class="card-header-text">
                    <h2 class="card-title">To-Do List</h2>
                    <p class="card-subtitle">{{ $todoPendingCount ?? 0 }} pending {{ ($todoPendingCount ?? 0) === 1 ? 'task' : 'tasks' }}</p>
                </div>
                <div class="card-actions">
                    <a href="{{ route('todos.index') }}" class="card-link">View all</a>
                </div>
            </div>
            <form action="{{ route('todos.store') }}" method="POST" class="todo-quick-form">
                @csrf
                <input type="text" name="title" class="form-control form-control-sm" placeholder="Quick add a task..." required maxlength="255">
                <input type="date" name="due_date" class="form-control form-control-sm" aria-label="Due date">
                <button type="submit" class="btn btn-primary btn-sm">Add</button>
            </form>
            <div class="todo-items">
                @forelse ($todos ?? collect() as $todo)
                    @php
                        $overdue = $todo->isOverdue();
                        $dueToday = $todo->isDueToday();
                    @endphp
                    <div class="todo-row {{ $overdue ? 'is-overdue' : '' }}">
                        <form action="{{ route('todos.toggle', $todo) }}" method="POST" class="todo-toggle-form">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="todo-check-btn" aria-label="Mark as completed" title="Complete task"></button>
                        </form>
                        <div class="todo-main">
                            <div class="todo-title-line">
                                <span class="todo-title">{{ $todo->title }}</span>
                                <span class="todo-priority todo-priority--{{ $todo->priority }}">{{ ucfirst($todo->priority) }}</span>
                                @if ($overdue)
                                    <span class="stock-badge stock-badge--out">Overdue</span>
                                @elseif ($dueToday)
                                    <span class="stock-badge stock-badge--low">Due Today</span>
                                @elseif ($todo->due_date)
                                    <span class="todo-due-chip">Due {{ $todo->due_date->format('d M Y') }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="todo-empty">
                        <x-admin.empty-state title="All caught up" description="No pending tasks right now. Add one above." />
                    </div>
                @endforelse
            </div>
        </section>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/dashboard.js') }}" defer></script>
@endpush
