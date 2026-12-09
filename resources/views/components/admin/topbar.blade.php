@props([
    'title' => 'Dashboard',
    'subtitle' => null,
])

@php
    $user = auth()->user();
    $displayName = $user?->name ?? 'User';
    $roleName = $user?->role?->name ?? 'Authenticated User';
    $parts = preg_split('/\s+/', trim($displayName)) ?: [];
    $initials = strtoupper(substr($parts[0] ?? 'U', 0, 1) . substr($parts[1] ?? ($parts[0] ?? 'U'), 1, 1));
    if (strlen($initials) < 2) {
        $initials = strtoupper(substr($displayName, 0, 2));
    }
@endphp

<header class="app-topbar">
    <div class="topbar-left">
        <button
            type="button"
            class="icon-btn sidebar-toggle-btn"
            id="sidebarToggle"
            aria-controls="adminSidebar"
            aria-expanded="true"
            aria-label="Toggle navigation sidebar"
            title="Toggle sidebar"
        >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="3" y1="6" x2="21" y2="6" />
                <line x1="3" y1="12" x2="21" y2="12" />
                <line x1="3" y1="18" x2="21" y2="18" />
            </svg>
        </button>

        <div class="topbar-context">
            <span class="topbar-title">{{ $title }}</span>
            @if (isset($subtitle) && trim((string) $subtitle) !== '')
                <span class="topbar-divider" aria-hidden="true">/</span>
                <span class="topbar-subtitle">{{ $subtitle }}</span>
            @endif
        </div>
    </div>

    <div class="topbar-right">
        {{-- Search Bar Placeholder --}}
        <form class="topbar-search" id="topbarSearchForm" role="search" autocomplete="off">
            <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="11" cy="11" r="8" />
                <line x1="21" y1="21" x2="16.65" y2="16.65" />
            </svg>
            <input
                type="search"
                id="topbarSearchInput"
                class="search-input"
                placeholder="Quick search..."
                aria-label="Quick search"
            >
            <kbd class="search-kbd" aria-hidden="true">/</kbd>
        </form>

        {{-- Notifications Dropdown --}}
        @php
            $reminders = $paymentReminders ?? ['items' => collect(), 'total_count' => 0, 'urgent_count' => 0, 'overdue_count' => 0, 'due_today_count' => 0, 'payable_total' => 0.0, 'receivable_total' => 0.0, 'urgent_summary' => null];
            $notifTotal = (int) ($reminders['total_count'] ?? 0);
            $notifUrgent = (int) ($reminders['urgent_count'] ?? 0);
            $urgentSummary = $reminders['urgent_summary'] ?? null;
        @endphp
        <div class="dropdown" data-dropdown>
            <button
                type="button"
                class="icon-btn topbar-notif-btn dropdown-trigger"
                id="notificationsToggle"
                aria-expanded="false"
                aria-haspopup="true"
                aria-controls="notificationsMenu"
                aria-label="Notifications{{ $notifTotal > 0 ? ' ('.$notifTotal.')' : '' }}"
                title="Payment notifications"
                data-urgent-key="{{ $urgentSummary['key'] ?? '' }}"
                data-urgent-message="{{ $urgentSummary['message'] ?? '' }}"
            >
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
                    <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
                </svg>
                @if ($notifTotal > 0)
                    <span class="topbar-notif-badge {{ $notifUrgent > 0 ? 'is-urgent' : '' }}">{{ $notifTotal > 99 ? '99+' : $notifTotal }}</span>
                @endif
            </button>

            <div class="dropdown-menu dropdown-menu-lg notif-menu" id="notificationsMenu" role="region" aria-label="Notifications panel" hidden>
                <div class="dropdown-header">
                    <span class="dropdown-title">Payment Notifications</span>
                    @if ($notifTotal > 0)
                        <span class="badge {{ $notifUrgent > 0 ? 'notif-badge-urgent' : 'badge-subtle' }}">{{ $notifTotal }} due</span>
                    @else
                        <span class="badge badge-neutral">Clear</span>
                    @endif
                </div>

                @if ($notifTotal > 0)
                    <div class="notif-summary-strip">
                        <span>Payables: <strong>{{ number_format((float) $reminders['payable_total'], 2) }}</strong></span>
                        <span>Receivables: <strong>{{ number_format((float) $reminders['receivable_total'], 2) }}</strong></span>
                    </div>
                    <div class="notif-list">
                        @foreach ($reminders['items'] as $item)
                            <div class="notif-item">
                                <div class="notif-item-top">
                                    <span class="notif-pill notif-pill--{{ $item['status'] }}">{{ $item['badge'] }}</span>
                                    <span class="notif-date">Due {{ $item['due_date_label'] }}</span>
                                </div>
                                <a href="{{ $item['invoice_url'] }}" class="notif-headline">{{ $item['headline'] }}</a>
                                <div class="notif-actions">
                                    <a href="{{ $item['invoice_url'] }}" class="notif-link">View invoice</a>
                                    <a href="{{ $item['action_url'] }}" class="notif-link notif-link--primary">{{ $item['action_label'] }}</a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="dropdown-empty">
                        <p class="dropdown-empty-title">No pending payment reminders</p>
                        <p class="dropdown-empty-text">Credit purchases and sales approaching or past due date will appear here automatically.</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- User Profile Dropdown --}}
        <div class="dropdown" data-dropdown>
            <button
                type="button"
                class="profile-btn dropdown-trigger"
                id="profileMenuToggle"
                aria-expanded="false"
                aria-haspopup="true"
                aria-controls="profileMenu"
            >
                <span class="profile-avatar" aria-hidden="true">{{ $initials }}</span>
                <span class="profile-meta">
                    <span class="profile-name">{{ $displayName }}</span>
                    <span class="profile-role">{{ $roleName }}</span>
                </span>
                <svg class="profile-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="6 9 12 15 18 9" />
                </svg>
            </button>

            <div class="dropdown-menu" id="profileMenu" role="menu" aria-label="User menu" hidden>
                <div class="dropdown-header dropdown-user-summary">
                    <span class="dropdown-title">{{ $displayName }}</span>
                    <span class="dropdown-subtitle">{{ $user?->email ?? 'Signed in' }}</span>
                </div>
                <div class="dropdown-divider"></div>
                <a href="{{ route('users.profile') }}" class="dropdown-item" role="menuitem">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2" />
                        <circle cx="12" cy="7" r="4" />
                    </svg>
                    <span>Profile</span>
                </a>
                <a href="{{ route('settings.index') }}" class="dropdown-item" role="menuitem">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="3" />
                        <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" />
                    </svg>
                    <span>Settings</span>
                </a>
                <div class="dropdown-divider"></div>
                <form method="POST" action="{{ route('logout') }}" class="dropdown-logout-form">
                    @csrf
                    <button type="submit" class="dropdown-item dropdown-item-danger dropdown-item-button" role="menuitem">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                            <polyline points="16 17 21 12 16 7" />
                            <line x1="21" y1="12" x2="9" y2="12" />
                        </svg>
                        <span>Sign Out</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>
