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
                <li class="nav-item">
                    <details class="nav-sub-details" @if (request()->routeIs('products.*', 'categories.*', 'units.*')) open @endif>
                        <summary class="nav-link nav-sub-toggle">
                            <span class="nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
                                    <path d="m3.3 7 8.7 5 8.7-5" />
                                    <path d="M12 22V12" />
                                </svg>
                            </span>
                            <span class="nav-label">Product Management</span>
                        </summary>
                        <ul class="nav-sublist">
                            <li><a href="{{ route('products.index') }}" class="nav-sublink {{ request()->routeIs('products.index', 'products.show', 'products.edit') ? 'is-active' : '' }}">Products</a></li>
                            <li><a href="{{ route('products.create') }}" class="nav-sublink {{ request()->routeIs('products.create') ? 'is-active' : '' }}">Add Product</a></li>
                            <li><a href="{{ route('categories.index') }}" class="nav-sublink {{ request()->routeIs('categories.*') ? 'is-active' : '' }}">Categories</a></li>
                            <li><a href="{{ route('units.index') }}" class="nav-sublink {{ request()->routeIs('units.*') ? 'is-active' : '' }}">Units</a></li>
                        </ul>
                    </details>
                </li>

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
                <li class="nav-item">
                    <details class="nav-sub-details" @if (request()->routeIs('purchases.*', 'purchase-orders.*', 'purchase-returns.*')) open @endif>
                        <summary class="nav-link nav-sub-toggle">
                            <span class="nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z" />
                                    <path d="M3 6h18" />
                                    <path d="M16 10a4 4 0 0 1-8 0" />
                                </svg>
                            </span>
                            <span class="nav-label">Purchases</span>
                        </summary>
                        <ul class="nav-sublist">
                            <li><a href="{{ route('purchases.index') }}" class="nav-sublink {{ request()->routeIs('purchases.*') ? 'is-active' : '' }}">Purchases</a></li>
                            <li><a href="{{ route('purchase-orders.index') }}" class="nav-sublink {{ request()->routeIs('purchase-orders.*') ? 'is-active' : '' }}">Purchase Orders (PO)</a></li>
                            <li><a href="{{ route('purchase-returns.index') }}" class="nav-sublink {{ request()->routeIs('purchase-returns.*') ? 'is-active' : '' }}">Purchase Returns</a></li>
                        </ul>
                    </details>
                </li>

                <li class="nav-item">
                    <details class="nav-sub-details" @if (request()->routeIs('sales.*', 'sale-orders.*', 'sales-returns.*')) open @endif>
                        <summary class="nav-link nav-sub-toggle">
                            <span class="nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z" />
                                    <path d="M8 7h8" />
                                    <path d="M8 11h8" />
                                    <path d="M8 15h5" />
                                </svg>
                            </span>
                            <span class="nav-label">Sales</span>
                        </summary>
                        <ul class="nav-sublist">
                            <li><a href="{{ route('sales.index') }}" class="nav-sublink {{ request()->routeIs('sales.*') ? 'is-active' : '' }}">Sales</a></li>
                            <li><a href="{{ route('sale-orders.index') }}" class="nav-sublink {{ request()->routeIs('sale-orders.*') ? 'is-active' : '' }}">Sale Orders (SO)</a></li>
                            <li><a href="{{ route('sales-returns.index') }}" class="nav-sublink {{ request()->routeIs('sales-returns.*') ? 'is-active' : '' }}">Sales Returns</a></li>
                        </ul>
                    </details>
                </li>

                <li class="nav-item">
                    <details class="nav-sub-details" @if (request()->routeIs('stock.*', 'warehouses.*')) open @endif>
                        <summary class="nav-link nav-sub-toggle">
                            <span class="nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M3 21h18" />
                                    <path d="M5 21V7l7-4 7 4v14" />
                                    <path d="M9 21v-6h6v6" />
                                    <path d="M9 10h.01" />
                                    <path d="M15 10h.01" />
                                </svg>
                            </span>
                            <span class="nav-label">Stock &amp; Warehouse</span>
                        </summary>
                        <ul class="nav-sublist">
                            <li><a href="{{ route('stock.dashboard') }}" class="nav-sublink {{ request()->routeIs('stock.*') && ! request()->routeIs('stock.cleanings.*', 'stock.opening.*', 'stock.transfers.*') ? 'is-active' : '' }}">Stock Dashboard</a></li>
                            <li><a href="{{ route('stock.opening.index') }}" class="nav-sublink {{ request()->routeIs('stock.opening.*') ? 'is-active' : '' }}">Opening Stock</a></li>
                            <li><a href="{{ route('warehouses.index') }}" class="nav-sublink {{ request()->routeIs('warehouses.*') ? 'is-active' : '' }}">Warehouses</a></li>
                            <li><a href="{{ route('stock.transfers.index') }}" class="nav-sublink {{ request()->routeIs('stock.transfers.*') ? 'is-active' : '' }}">Stock Transfers</a></li>
                            <li><a href="{{ route('stock.cleanings.index') }}" class="nav-sublink {{ request()->routeIs('stock.cleanings.*') ? 'is-active' : '' }}">Stock Cleaning</a></li>
                        </ul>
                    </details>
                </li>

                @php
                    $chequeDueCount = (int) ($dueChequesCount ?? 0);
                    $payChequeAlertCount = $paymentDueTotal + $chequeDueCount;
                    $payChequeBadge = $payChequeAlertCount > 0 ? ($payChequeAlertCount > 99 ? '99+' : (string) $payChequeAlertCount) : null;
                @endphp
                <li class="nav-item">
                    <details class="nav-sub-details" @if (request()->routeIs('payments.*', 'cheques.*')) open @endif>
                        <summary class="nav-link nav-sub-toggle {{ $payChequeBadge ? 'has-alert' : '' }}">
                            <span class="nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="2" y="5" width="20" height="14" rx="2" />
                                    <line x1="2" y1="10" x2="22" y2="10" />
                                    <line x1="6" y1="15" x2="10" y2="15" />
                                </svg>
                            </span>
                            <span class="nav-label">Payments &amp; Cheques</span>
                            @if ($payChequeBadge)
                                <span class="nav-badge nav-badge--danger" title="{{ $paymentDueTitle ?? '' }}">{{ $payChequeBadge }}</span>
                            @endif
                        </summary>
                        <ul class="nav-sublist">
                            <li><a href="{{ route('payments.dashboard') }}" class="nav-sublink {{ request()->routeIs('payments.dashboard') ? 'is-active' : '' }}">Payments Dashboard</a></li>
                            <li><a href="{{ route('payments.receipts.create') }}" class="nav-sublink {{ request()->routeIs('payments.receipts.*') ? 'is-active' : '' }}">Receipt Voucher</a></li>
                            <li><a href="{{ route('payments.outgoing.create') }}" class="nav-sublink {{ request()->routeIs('payments.outgoing.*') ? 'is-active' : '' }}">Payment Voucher</a></li>
                            <li><a href="{{ route('payments.dues') }}" class="nav-sublink {{ request()->routeIs('payments.dues') ? 'is-active' : '' }}">Payment Dues @if ($paymentDueBadge) ({{ $paymentDueBadge }}) @endif</a></li>
                            <li><a href="{{ route('payments.history') }}" class="nav-sublink {{ request()->routeIs('payments.history') ? 'is-active' : '' }}">Payment History</a></li>
                            <li><a href="{{ route('cheques.index') }}" class="nav-sublink {{ request()->routeIs('cheques.*') ? 'is-active' : '' }}">Cheques @if ($chequeDueCount > 0) ({{ $chequeDueCount }}) @endif</a></li>
                        </ul>
                    </details>
                </li>
            </ul>
        </div>

        <div class="nav-section">
            <div class="nav-section-title">Insights &amp; System</div>
            <ul class="nav-list">
                <li class="nav-item">
                    <details class="nav-sub-details" @if (request()->routeIs('accounting.*', 'ledger.*', 'expenses.*')) open @endif>
                        <summary class="nav-link nav-sub-toggle">
                            <span class="nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M3 3v18h18" />
                                    <path d="M7 15l4-4 3 3 5-6" />
                                    <path d="M16 8h3v3" />
                                </svg>
                            </span>
                            <span class="nav-label">Accounting</span>
                        </summary>
                        <ul class="nav-sublist">
                            <li><a href="{{ route('accounting.dashboard') }}" class="nav-sublink {{ request()->routeIs('accounting.dashboard') ? 'is-active' : '' }}">Accounting Dashboard</a></li>
                            <li><a href="{{ route('ledger.index') }}" class="nav-sublink {{ request()->routeIs('ledger.*') ? 'is-active' : '' }}">Party Ledgers</a></li>
                            <li><a href="{{ route('accounting.trial-balance') }}" class="nav-sublink {{ request()->routeIs('accounting.trial-balance') ? 'is-active' : '' }}">Trial Balance</a></li>
                            <li><a href="{{ route('accounting.chart.index') }}" class="nav-sublink {{ request()->routeIs('accounting.chart.*') ? 'is-active' : '' }}">Chart of Accounts</a></li>
                            <li><a href="{{ route('accounting.journals.index') }}" class="nav-sublink {{ request()->routeIs('accounting.journals.*') ? 'is-active' : '' }}">Journal Entries</a></li>
                            <li><a href="{{ route('accounting.general-ledger') }}" class="nav-sublink {{ request()->routeIs('accounting.general-ledger') ? 'is-active' : '' }}">General Ledger</a></li>
                            <li><a href="{{ route('expenses.index') }}" class="nav-sublink {{ request()->routeIs('expenses.*') ? 'is-active' : '' }}">Expenses</a></li>
                        </ul>
                    </details>
                </li>

                <li class="nav-item">
                    <details class="nav-sub-details" @if (request()->routeIs('reports.*')) open @endif>
                        <summary class="nav-link nav-sub-toggle">
                            <span class="nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <line x1="18" y1="20" x2="18" y2="10" />
                                    <line x1="12" y1="20" x2="12" y2="4" />
                                    <line x1="6" y1="20" x2="6" y2="14" />
                                </svg>
                            </span>
                            <span class="nav-label">Reports</span>
                        </summary>
                        <ul class="nav-sublist">
                            <li><a href="{{ route('reports.index') }}" class="nav-sublink {{ request()->routeIs('reports.index') ? 'is-active' : '' }}">Reports Overview</a></li>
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
                            <li><a href="{{ route('reports.show', 'broker-ledger') }}" class="nav-sublink {{ request()->is('reports/broker-ledger') ? 'is-active' : '' }}">Broker Ledger</a></li>
                            <li><a href="{{ route('reports.show', 'profit-and-loss') }}" class="nav-sublink {{ request()->is('reports/profit-and-loss') ? 'is-active' : '' }}">Profit &amp; Loss</a></li>
                            <li><a href="{{ route('reports.show', 'trial-balance') }}" class="nav-sublink {{ request()->is('reports/trial-balance') ? 'is-active' : '' }}">Trial Balance</a></li>
                            <li><a href="{{ route('reports.show', 'todo-tasks') }}" class="nav-sublink {{ request()->is('reports/todo-tasks') ? 'is-active' : '' }}">To-Do Tasks</a></li>
                        </ul>
                    </details>
                </li>

                <li class="nav-item">
                    <details class="nav-sub-details" @if (request()->routeIs('users.*', 'roles.*', 'settings.*')) open @endif>
                        <summary class="nav-link nav-sub-toggle">
                            <span class="nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                            </span>
                            <span class="nav-label">Administration</span>
                        </summary>
                        <ul class="nav-sublist">
                            <li><a href="{{ route('users.index') }}" class="nav-sublink {{ request()->routeIs('users.*') ? 'is-active' : '' }}">Users</a></li>
                            <li><a href="{{ route('roles.index') }}" class="nav-sublink {{ request()->routeIs('roles.*') ? 'is-active' : '' }}">Roles &amp; Permissions</a></li>
                            <li><a href="{{ route('settings.index') }}" class="nav-sublink {{ request()->routeIs('settings.*') ? 'is-active' : '' }}">Settings</a></li>
                        </ul>
                    </details>
                </li>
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
