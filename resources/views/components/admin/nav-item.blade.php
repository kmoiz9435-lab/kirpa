@props([
    'label',
    'href' => '#',
    'active' => false,
    'placeholder' => false,
    'badge' => null,
    'badgeVariant' => null,
    'badgeTitle' => null,
])

<li class="nav-item">
    <a
        href="{{ $href }}"
        class="nav-link {{ $active ? 'is-active' : '' }} {{ $badge !== null && $badge !== '' && $badgeVariant === 'danger' ? 'has-alert' : '' }}"
        title="{{ $badgeTitle ? $label.' — '.$badgeTitle : $label }}"
        @if ($active) aria-current="page" @endif
        @if ($placeholder) data-nav-placeholder="{{ $label }}" @endif
    >
        <span class="nav-icon" aria-hidden="true">
            {{ $icon ?? $slot }}
        </span>
        <span class="nav-label">{{ $label }}</span>
        @if ($badge !== null && $badge !== '')
            <span class="nav-badge {{ $badgeVariant ? 'nav-badge--'.$badgeVariant : '' }}">{{ $badge }}</span>
        @endif
    </a>
</li>
