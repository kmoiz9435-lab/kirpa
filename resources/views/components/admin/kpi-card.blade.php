@props([
    'label',
    'value' => '—',
    'note' => 'Awaiting module data',
    'tone' => 'blue',
    'status' => 'Empty',
])

<article class="kpi-card kpi-card--v2">
    <div class="kpi-card-top">
        <div class="kpi-card-heading">
            <span class="kpi-label">{{ $label }}</span>
            <span class="kpi-value">{{ $value }}</span>
        </div>
        @if (isset($icon))
            <span class="kpi-icon kpi-icon--{{ $tone }}" aria-hidden="true">
                {{ $icon }}
            </span>
        @endif
    </div>

    <div class="kpi-card-bottom">
        <span class="kpi-note">{{ $note }}</span>
        @if ($status)
            <span class="kpi-status-pill">{{ $status }}</span>
        @endif
    </div>
</article>
