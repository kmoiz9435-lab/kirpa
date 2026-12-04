@props([
    'label',
    'href' => '#',
    'active' => false,
    'placeholder' => false,
    'badge' => null,
])

<li class="nav-item">
    <a
        href="{{ $href }}"
        class="nav-link {{ $active ? 'is-active' : '' }}"
        title="{{ $label }}"
        @if ($active) aria-current="page" @endif
        @if ($placeholder) data-nav-placeholder="{{ $label }}" @endif
    >
        <span class="nav-icon" aria-hidden="true">
            {{ $icon ?? $slot }}
        </span>
        <span class="nav-label">{{ $label }}</span>
        @if ($badge)
            <span class="nav-badge">{{ $badge }}</span>
        @endif
    </a>
</li>
