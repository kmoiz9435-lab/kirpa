@php
    $paymentDueTotal = (int) ($paymentReminders['total_count'] ?? 0);
    $paymentDueUrgent = (int) ($paymentReminders['urgent_count'] ?? 0);
    $paymentDueUpcoming = (int) ($paymentReminders['upcoming_count'] ?? 0);
    $paymentDueBadge = $paymentDueTotal > 0 ? ($paymentDueTotal > 99 ? '99+' : (string) $paymentDueTotal) : null;
    $paymentDueTitle = $paymentDueTotal > 0
        ? $paymentDueTotal.' payment '.($paymentDueTotal === 1 ? 'due' : 'dues').' ('.$paymentDueUrgent.' due/overdue, '.$paymentDueUpcoming.' upcoming)'
        : null;

    $todoPending = (int) ($todoCounts['pending'] ?? 0);
    $todoUrgent = (int) ($todoCounts['urgent'] ?? 0);
    $todoBadge = $todoPending > 0 ? ($todoPending > 99 ? '99+' : (string) $todoPending) : null;
    $todoTitle = $todoPending > 0
        ? $todoPending.' pending '.($todoPending === 1 ? 'task' : 'tasks').($todoUrgent > 0 ? ' ('.$todoUrgent.' due/overdue)' : '')
        : null;
@endphp

<aside class="app-sidebar" id="adminSidebar" aria-label="Primary navigation">
    {{-- Brand Header --}}
    <div class="sidebar-header">
        <a href="{{ route('admin.dashboard') }}" class="brand-link" title="{{ app(\App\Services\CompanyService::class)->name() }}">
            <img src="{{ asset('assets/images/sindh-shahbaz-logo.jpg') }}"
                 alt="{{ app(\App\Services\CompanyService::class)->name() }} Logo"
                 class="brand-logo">
            <span class="brand-text">
                <span class="brand-name">{{ app(\App\Services\CompanyService::class)->name() }}</span>
                <span class="brand-tagline">ProWave Technologies &middot; +923259385085</span>
            </span>
        </a>

        <button
            type="button"
            class="sidebar-close-btn"
            id="sidebarCloseBtn"
            aria-label="Close navigation menu"
        >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="18" y1="6" x2="6" y2="18" />
                <line x1="6" y1="6" x2="18" y2="18" />
            </svg>
        </button>
    </div>

    {{-- Scrollable Navigation Menu --}}
    <nav class="sidebar-nav" aria-label="Sidebar modules">
        <div class="nav-section">
            <div class="nav-section-title">Overview</div>
            <ul class="nav-list">
                <x-admin.nav-item
                    label="Dashboard"
                    :href="route('admin.dashboard')"
                    :active="request()->routeIs('admin.dashboard')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="3" width="7" height="9" rx="1.5" />
                            <rect x="14" y="3" width="7" height="5" rx="1.5" />
                            <rect x="14" y="12" width="7" height="9" rx="1.5" />
                            <rect x="3" y="16" width="7" height="5" rx="1.5" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="To-Do List"
                    :href="route('todos.index')"
                    :active="request()->routeIs('todos.*')"
                    :badge="$todoBadge"
                    :badge-variant="$todoUrgent > 0 ? 'danger' : null"
                    :badge-title="$todoTitle"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 11l3 3L22 4" />
                            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>
            </ul>
        </div>

        <div class="nav-section">
            <div class="nav-section-title">Catalog &amp; Contacts</div>
            <ul class="nav-list">
                <x-admin.nav-item
                    label="Products"
                    :href="route('products.index')"
                    :active="request()->routeIs('products.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
                            <path d="m3.3 7 8.7 5 8.7-5" />
                            <path d="M12 22V12" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Categories"
                    :href="route('categories.index')"
                    :active="request()->routeIs('categories.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 6h16" />
                            <path d="M4 12h16" />
                            <path d="M4 18h10" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Units"
                    :href="route('units.index')"
                    :active="request()->routeIs('units.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21.3 15.3a2.4 2.4 0 0 1 0 3.4l-2.6 2.6a2.4 2.4 0 0 1-3.4 0L2.7 8.7a2.41 2.41 0 0 1 0-3.4l2.6-2.6a2.41 2.41 0 0 1 3.4 0Z" />
                            <path d="m14.5 12.5 2-2" />
                            <path d="m11.5 9.5 2-2" />
                            <path d="m8.5 6.5 2-2" />
                            <path d="m17.5 15.5 2-2" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Parties"
                    :href="route('parties.index')"
                    :active="request()->routeIs('parties.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                            <circle cx="9" cy="7" r="4" />
                            <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Brokers"
                    :href="route('brokers.index')"
                    :active="request()->routeIs('brokers.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                            <circle cx="9" cy="7" r="4" />
                            <path d="M19 8v6" />
                            <path d="M22 11h-6" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>
            </ul>
        </div>

        <div class="nav-section">
            <div class="nav-section-title">Trading Operations</div>
            <ul class="nav-list">
                <x-admin.nav-item
                    label="Purchase Orders"
                    :href="route('purchase-orders.index')"
                    :active="request()->routeIs('purchase-orders.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" />
                            <rect x="9" y="3" width="6" height="4" rx="1" />
                            <path d="M9 14l2 2 4-4" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Purchases"
                    :href="route('purchases.index')"
                    :active="request()->routeIs('purchases.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z" />
                            <path d="M3 6h18" />
                            <path d="M16 10a4 4 0 0 1-8 0" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Sale Orders"
                    :href="route('sale-orders.index')"
                    :active="request()->routeIs('sale-orders.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" />
                            <rect x="9" y="3" width="6" height="4" rx="1" />
                            <path d="M9 12h6" />
                            <path d="M9 16h4" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Sales"
                    :href="route('sales.index')"
                    :active="request()->routeIs('sales.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z" />
                            <path d="M8 7h8" />
                            <path d="M8 11h8" />
                            <path d="M8 15h5" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Sales Returns"
                    :href="route('sales-returns.index')"
                    :active="request()->routeIs('sales-returns.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 14 4 9l5-5" />
                            <path d="M4 9h10a6 6 0 0 1 0 12h-2" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Purchase Returns"
                    :href="route('purchase-returns.index')"
                    :active="request()->routeIs('purchase-returns.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="m15 14 5-5-5-5" />
                            <path d="M20 9H10a6 6 0 0 0 0 12h2" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Stock"
                    :href="route('stock.dashboard')"
                    :active="request()->routeIs('stock.*') && ! request()->routeIs('stock.cleanings.*', 'stock.opening.*', 'stock.transfers.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 21h18" />
                            <path d="M5 21V7l7-4 7 4v14" />
                            <path d="M9 21v-6h6v6" />
                            <path d="M9 10h.01" />
                            <path d="M15 10h.01" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Opening Stock"
                    :href="route('stock.opening.index')"
                    :active="request()->routeIs('stock.opening.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 5v14" />
                            <path d="M5 12h14" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Warehouses"
                    :href="route('warehouses.index')"
                    :active="request()->routeIs('warehouses.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 8.35V20a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8.35A2 2 0 0 1 3.26 6.5l8-3.2a2 2 0 0 1 1.48 0l8 3.2A2 2 0 0 1 22 8.35Z" />
                            <path d="M6 18h12" />
                            <path d="M6 14h12" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Stock Transfers"
                    :href="route('stock.transfers.index')"
                    :active="request()->routeIs('stock.transfers.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M17 3l4 4-4 4" />
                            <path d="M3 7h18" />
                            <path d="M7 21l-4-4 4-4" />
                            <path d="M21 17H3" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Stock Cleaning"
                    :href="route('stock.cleanings.index')"
                    :active="request()->routeIs('stock.cleanings.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 3v4" />
                            <path d="M10 7h4" />
                            <path d="M5 21h14l-2-10H7L5 21Z" />
                            <path d="M9 15h6" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Payments"
                    :href="route('payments.dashboard')"
                    :active="request()->routeIs('payments.*')"
                    :badge="$paymentDueBadge"
                    :badge-variant="$paymentDueBadge ? 'danger' : null"
                    :badge-title="$paymentDueTitle"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="2" y="5" width="20" height="14" rx="2" />
                            <line x1="2" y1="10" x2="22" y2="10" />
                            <line x1="6" y1="15" x2="10" y2="15" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Cheques"
                    :href="route('cheques.index')"
                    :active="request()->routeIs('cheques.*')"
                    :badge="($dueChequesCount ?? 0) > 0 ? (string) $dueChequesCount : null"
                    :badge-variant="($dueChequesCount ?? 0) > 0 ? 'danger' : null"
                    :badge-title="($dueChequesCount ?? 0) > 0 ? $dueChequesCount.' cheque(s) due or overdue' : null"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="6" width="18" height="12" rx="2" />
                            <path d="M7 10h6" />
                            <path d="M7 14h10" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>
            </ul>
        </div>

        <div class="nav-section">
            <div class="nav-section-title">Insights &amp; System</div>
            <ul class="nav-list">
                <x-admin.nav-item
                    label="Accounting"
                    :href="route('accounting.dashboard')"
                    :active="request()->routeIs('accounting.*') && ! request()->routeIs('accounting.trial-balance')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 3v18h18" />
                            <path d="M7 15l4-4 3 3 5-6" />
                            <path d="M16 8h3v3" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Party Ledgers"
                    :href="route('ledger.index')"
                    :active="request()->routeIs('ledger.*')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item
                    label="Trial Balance"
                    :href="route('accounting.trial-balance')"
                    :active="request()->routeIs('accounting.trial-balance')"
                >
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 3v18" />
                            <path d="M5 7h14" />
                            <path d="M3 14h6" />
                            <path d="M15 14h6" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item label="Reports" :href="route('reports.index')" :active="request()->routeIs('reports.index')">
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="18" y1="20" x2="18" y2="10" />
                            <line x1="12" y1="20" x2="12" y2="4" />
                            <line x1="6" y1="20" x2="6" y2="14" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <li class="nav-item">
                    <details class="nav-sub-details" @if (request()->routeIs('reports.show')) open @endif>
                        <summary class="nav-link nav-sub-toggle">
                            <span class="nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                    <polyline points="14 2 14 8 20 8" />
                                </svg>
                            </span>
                            <span class="nav-label">All Reports</span>
                        </summary>
                        <ul class="nav-sublist">
                            <li><a href="{{ route('reports.show', 'item-stock-summary') }}" class="nav-sublink {{ request()->is('reports/item-stock-summary') ? 'is-active' : '' }}">Item Stock Report</a></li>
                            <li><a href="{{ route('reports.show', 'warehouse-stock') }}" class="nav-sublink {{ request()->is('reports/warehouse-stock') ? 'is-active' : '' }}">Warehouse Stock</a></li>
                            <li><a href="{{ route('reports.show', 'stock-cleaning') }}" class="nav-sublink {{ request()->is('reports/stock-cleaning') ? 'is-active' : '' }}">Stock Cleaning</a></li>
                            <li><a href="{{ route('reports.show', 'stock-packing') }}" class="nav-sublink {{ request()->is('reports/stock-packing') ? 'is-active' : '' }}">Bag &amp; Loose Packing</a></li>
                            <li><a href="{{ route('reports.show', 'stock-valuation') }}" class="nav-sublink {{ request()->is('reports/stock-valuation') ? 'is-active' : '' }}">Stock Valuation</a></li>
                            <li><a href="{{ route('reports.show', 'sales-daily') }}" class="nav-sublink {{ request()->is('reports/sales-daily') ? 'is-active' : '' }}">Daily Sales</a></li>
                            <li><a href="{{ route('reports.show', 'sales-product-wise') }}" class="nav-sublink {{ request()->is('reports/sales-product-wise') ? 'is-active' : '' }}">Product-wise Sales</a></li>
                            <li><a href="{{ route('reports.show', 'purchases-daily') }}" class="nav-sublink {{ request()->is('reports/purchases-daily') ? 'is-active' : '' }}">Daily Purchases</a></li>
                            <li><a href="{{ route('reports.show', 'payment-dues') }}" class="nav-sublink {{ request()->is('reports/payment-dues') ? 'is-active' : '' }}">Payment Dues</a></li>
                            <li><a href="{{ route('reports.show', 'cheque-report') }}" class="nav-sublink {{ request()->is('reports/cheque-report') ? 'is-active' : '' }}">Cheque Report</a></li>
                            <li><a href="{{ route('reports.show', 'party-outstanding') }}" class="nav-sublink {{ request()->is('reports/party-outstanding') ? 'is-active' : '' }}">Party Outstanding</a></li>
                            <li><a href="{{ route('reports.show', 'profit-and-loss') }}" class="nav-sublink {{ request()->is('reports/profit-and-loss') ? 'is-active' : '' }}">Profit &amp; Loss</a></li>
                            <li><a href="{{ route('reports.show', 'trial-balance') }}" class="nav-sublink {{ request()->is('reports/trial-balance') ? 'is-active' : '' }}">Trial Balance</a></li>
                            <li><a href="{{ route('reports.show', 'todo-tasks') }}" class="nav-sublink {{ request()->is('reports/todo-tasks') ? 'is-active' : '' }}">To-Do Tasks</a></li>
                        </ul>
                    </details>
                </li>

                <x-admin.nav-item label="Expenses" :href="route('expenses.index')" :active="request()->routeIs('expenses.*')">
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="2" y="5" width="20" height="14" rx="2" />
                            <line x1="2" y1="10" x2="22" y2="10" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item label="Users" :href="route('users.index')" :active="request()->routeIs('users.*')">
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                            <circle cx="9" cy="7" r="4" />
                            <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item label="Roles & Permissions" :href="route('roles.index')" :active="request()->routeIs('roles.*')">
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                            <path d="m9 12 2 2 4-4" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>

                <x-admin.nav-item label="Settings" :href="route('settings.index')" :active="request()->routeIs('settings.*')">
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                    </x-slot:icon>
                </x-admin.nav-item>
            </ul>
        </div>
    </nav>

    {{-- Sidebar Footer --}}
    <div class="sidebar-footer">
        <div class="sidebar-env-card">
            <span class="env-indicator" aria-hidden="true"></span>
            <div class="env-meta">
                <span class="env-title">Trading Workspace</span>
                <span class="env-subtitle">ERP Workspace</span>
            </div>
        </div>
    </div>
</aside>
