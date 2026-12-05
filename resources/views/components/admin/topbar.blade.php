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
        <div class="dropdown" data-dropdown>
            <button
                type="button"
                class="icon-btn dropdown-trigger"
                id="notificationsToggle"
                aria-expanded="false"
                aria-haspopup="true"
                aria-controls="notificationsMenu"
                aria-label="Notifications"
                title="Notifications"
            >
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
                    <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
                </svg>
            </button>

            <div class="dropdown-menu dropdown-menu-lg" id="notificationsMenu" role="region" aria-label="Notifications panel" hidden>
                <div class="dropdown-header">
                    <span class="dropdown-title">Notifications</span>
                    <span class="badge badge-neutral">Placeholder</span>
                </div>
                <div class="dropdown-empty">
                    <p class="dropdown-empty-title">No alerts yet</p>
                    <p class="dropdown-empty-text">Stock alerts, payment reminders, and order notices will appear here once modules are implemented.</p>
                </div>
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
