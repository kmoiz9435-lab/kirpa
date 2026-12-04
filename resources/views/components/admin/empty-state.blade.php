@props([
    'title',
    'description',
    'actionLabel' => null,
    'actionPlaceholder' => null,
])

<div class="empty-state">
    <div class="empty-state-icon" aria-hidden="true">
        @if (isset($icon))
            {{ $icon }}
        @else
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                <polyline points="14 2 14 8 20 8" />
                <line x1="9" y1="13" x2="15" y2="13" />
                <line x1="9" y1="17" x2="13" y2="17" />
            </svg>
        @endif
    </div>
    <p class="empty-state-title">{{ $title }}</p>
    <p class="empty-state-desc">{{ $description }}</p>
    @if ($actionLabel)
        <button
            type="button"
            class="btn btn-sm btn-outline"
            data-nav-placeholder="{{ $actionPlaceholder ?? $actionLabel }}"
        >
            {{ $actionLabel }}
        </button>
    @endif
</div>
