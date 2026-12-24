@extends('layouts.admin')

@section('title', 'Stock Cleaning — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Cleaning & Curancet / Byproduct separation')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
    <style>
        .cleaning-table-wrap {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        .cleaning-table {
            width: 100%;
            min-width: 1020px;
            border-collapse: separate;
            border-spacing: 0;
        }
        .cleaning-table thead th {
            padding: 12px 14px;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            white-space: nowrap;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }
        .cleaning-table tbody td {
            padding: 12px 14px;
            font-size: 0.84rem;
            vertical-align: middle;
            border-bottom: 1px solid #f1f5f9;
            white-space: nowrap;
        }
        .cleaning-table tbody tr:hover {
            background: #f8fafc;
        }
        .cleaning-table tbody tr.is-age-red {
            background: #fff5f5;
        }
        .cleaning-table tbody tr.is-age-orange {
            background: #fffaf0;
        }
        .cleaning-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 600;
            white-space: nowrap;
        }
        .cleaning-badge-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: currentColor;
        }
        .cleaning-badge--green {
            background: #dcfce7;
            color: #166534;
        }
        .cleaning-badge--orange {
            background: #ffedd5;
            color: #c2410c;
        }
        .cleaning-badge--red {
            background: #fee2e2;
            color: #b91c1c;
        }
        .cleaning-badge--neutral {
            background: #fef3c7;
            color: #92400e;
        }
        .cleaning-mobile-list {
            display: none;
            gap: 12px;
            padding: 12px;
        }
        .cleaning-mobile-card {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            background: #ffffff;
            padding: 14px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .cleaning-mobile-card.is-age-red {
            border-left: 4px solid #dc2626;
            background: #fffafa;
        }
        .cleaning-mobile-card.is-age-orange {
            border-left: 4px solid #ea580c;
            background: #fffbf5;
        }
        .cleaning-mobile-card.is-age-green {
            border-left: 4px solid #16a34a;
        }
        .cleaning-mobile-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
        }
        .cleaning-mobile-meta {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .cleaning-mobile-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px 12px;
            margin: 0;
        }
        .cleaning-mobile-grid dt {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
        }
        .cleaning-mobile-grid dd {
            margin: 0;
            font-size: 0.85rem;
            font-weight: 600;
            color: #0f172a;
        }
        .cleaning-mobile-actions {
            display: flex;
            gap: 8px;
        }
        .cleaning-mobile-actions .btn {
            flex: 1;
            justify-content: center;
        }
        @media (max-width: 1023px) {
            .cleaning-table-wrap { display: none; }
            .cleaning-mobile-list { display: grid; }
        }
        @media (max-width: 575px) {
            .cleaning-mobile-head { flex-direction: column; }
        }
    </style>
@endpush

@section('content')
    <x-admin.page-header title="Stock Cleaning" subtitle="Convert raw purchased stock into separate Cleaned stock and Curancet / Byproduct stock.">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('stock.cleanings.create') }}" class="btn btn-primary">New Cleaning Batch</a>
                <a href="{{ route('stock.current') }}" class="btn btn-outline">Current Stock</a>
                <a href="{{ route('stock.dashboard') }}" class="btn btn-outline">Stock Dashboard</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <section class="stock-kpi-grid" aria-label="Cleaning summary">
        <x-admin.kpi-card label="Cleaning Batches" :value="(string) $totals['batches']" note="Total batches processed" tone="blue" />
        <x-admin.kpi-card label="Raw Stock Used" :value="number_format($totals['raw_used'], 3)" note="Total input cleaned" tone="indigo" />
        <x-admin.kpi-card label="Cleaned Output" :value="number_format($totals['cleaned_out'], 3)" note="Ready for sale" tone="emerald" />
        <x-admin.kpi-card label="Curancet / Byproduct" :value="number_format($totals['byproduct_out'], 3)" note="Separate byproduct stock" tone="amber" />
        <x-admin.kpi-card label="Wastage / Loss" :value="number_format($totals['wastage'], 3)" note="Cleaning dust / loss" tone="rose" />
    </section>

    <section class="card stock-card" aria-label="Cleaning batches history">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Cleaning History</h2>
                <p class="card-subtitle">{{ $batches->total() }} batch(es) · Green = Completed · Orange = Pending 1–2 days · Red = Pending 3+ days</p>
            </div>
        </div>

        <form method="GET" action="{{ route('stock.cleanings.index') }}" class="stock-filters" role="search">
            <div class="filter-field filter-field--search">
                <label for="cleaningSearch" class="sr-only">Search batches</label>
                <input type="search" id="cleaningSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Batch number or product name" autocomplete="off">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($search !== '')
                    <a href="{{ route('stock.cleanings.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="cleaning-table-wrap">
            <table class="data-table stock-table cleaning-table">
                <thead>
                    <tr>
                        <th scope="col">Batch &amp; Date</th>
                        <th scope="col">Raw Product</th>
                        <th scope="col" class="text-right">Input</th>
                        <th scope="col">Cleaned Output</th>
                        <th scope="col">Curancet / Byproduct</th>
                        <th scope="col">Dal / Packing</th>
                        <th scope="col" class="text-right">Wastage</th>
                        <th scope="col">Status &amp; Aging</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($batches as $batch)
                        @php
                            $isCompleted = $batch->isCompleted();
                            $daysPending = $isCompleted ? 0 : (int) $batch->cleaning_date->copy()->startOfDay()->diffInDays(now()->startOfDay());
                            if ($isCompleted) {
                                $badgeClass = 'green';
                                $rowClass = 'is-age-green';
                                $statusText = 'Completed';
                            } elseif ($daysPending >= 3) {
                                $badgeClass = 'red';
                                $rowClass = 'is-age-red';
                                $statusText = 'Pending · '.$daysPending.' days';
                            } elseif ($daysPending >= 1) {
                                $badgeClass = 'orange';
                                $rowClass = 'is-age-orange';
                                $statusText = 'Pending · '.$daysPending.' '.($daysPending === 1 ? 'day' : 'days');
                            } else {
                                $badgeClass = 'neutral';
                                $rowClass = '';
                                $statusText = 'Pending · Today';
                            }
                        @endphp
                        <tr class="{{ $rowClass }}">
                            <td>
                                <a href="{{ route('stock.cleanings.show', $batch) }}" class="record-code">{{ $batch->batch_number }}</a>
                                <span class="record-subtitle">{{ $batch->cleaning_date->format('d M Y') }}</span>
                            </td>
                            <td>
                                <span class="record-name">{{ $batch->sourceProduct?->product_name ?? '—' }}</span>
                            </td>
                            <td class="text-right numeric">{{ number_format((float) $batch->input_quantity, 3) }}</td>
                            <td>
                                <span class="record-name">{{ $batch->cleanedProduct?->product_name ?? '—' }}</span>
                                <span class="record-subtitle numeric"><strong>{{ number_format((float) $batch->cleaned_quantity, 3) }}</strong></span>
                            </td>
                            <td>
                                <span class="record-name">{{ $batch->byproductProduct?->product_name ?? '—' }}</span>
                                <span class="record-subtitle numeric">{{ number_format((float) $batch->byproduct_quantity, 3) }}</span>
                            </td>
                            <td>
                                @if ($batch->has_milling)
                                    <span>Dal: {{ number_format((float) $batch->dal_quantity, 3) }}</span>
                                @endif
                                @if ($batch->packing_mode !== 'loose')
                                    <span class="record-subtitle">{{ $batch->bag_count }}x {{ number_format((float) $batch->bag_weight, 0) }} KG Bag</span>
                                @else
                                    <span class="record-subtitle">Loose</span>
                                @endif
                            </td>
                            <td class="text-right numeric">{{ number_format((float) $batch->wastage_quantity, 3) }}</td>
                            <td>
                                <span class="cleaning-badge cleaning-badge--{{ $badgeClass }}">
                                    <span class="cleaning-badge-dot" aria-hidden="true"></span>
                                    {{ $statusText }}
                                </span>
                            </td>
                            <td class="col-actions">
                                <div class="row-actions">
                                    <a href="{{ route('stock.cleanings.show', $batch) }}" class="btn btn-outline btn-sm">View</a>
                                    @if ($batch->isPending() || auth()->user()?->isSuperAdmin())
                                        <a href="{{ route('stock.cleanings.edit', $batch) }}" class="btn btn-primary btn-sm">Edit</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="table-empty-cell">No cleaning batches recorded yet. Click "New Cleaning Batch" to start.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="cleaning-mobile-list" aria-label="Cleaning batches mobile list">
            @forelse ($batches as $batch)
                @php
                    $isCompleted = $batch->isCompleted();
                    $daysPending = $isCompleted ? 0 : (int) $batch->cleaning_date->copy()->startOfDay()->diffInDays(now()->startOfDay());
                    if ($isCompleted) {
                        $badgeClass = 'green';
                        $cardClass = 'is-age-green';
                        $statusText = 'Completed';
                    } elseif ($daysPending >= 3) {
                        $badgeClass = 'red';
                        $cardClass = 'is-age-red';
                        $statusText = 'Pending · '.$daysPending.' days';
                    } elseif ($daysPending >= 1) {
                        $badgeClass = 'orange';
                        $cardClass = 'is-age-orange';
                        $statusText = 'Pending · '.$daysPending.' '.($daysPending === 1 ? 'day' : 'days');
                    } else {
                        $badgeClass = 'neutral';
                        $cardClass = '';
                        $statusText = 'Pending · Today';
                    }
                @endphp
                <article class="cleaning-mobile-card {{ $cardClass }}">
                    <div class="cleaning-mobile-head">
                        <div class="cleaning-mobile-meta">
                            <a href="{{ route('stock.cleanings.show', $batch) }}" class="record-code">{{ $batch->batch_number }}</a>
                            <span class="record-subtitle">{{ $batch->cleaning_date->format('d M Y') }}</span>
                            <strong style="font-size: 0.92rem; color: #0f172a; margin-top: 2px;">{{ $batch->sourceProduct?->product_name ?? '—' }}</strong>
                        </div>
                        <span class="cleaning-badge cleaning-badge--{{ $badgeClass }}">
                            <span class="cleaning-badge-dot" aria-hidden="true"></span>
                            {{ $statusText }}
                        </span>
                    </div>
                    <dl class="cleaning-mobile-grid">
                        <div><dt>Input</dt><dd class="numeric">{{ number_format((float) $batch->input_quantity, 3) }}</dd></div>
                        <div><dt>Cleaned</dt><dd class="numeric">{{ number_format((float) $batch->cleaned_quantity, 3) }}</dd></div>
                        <div><dt>Curancet</dt><dd class="numeric">{{ number_format((float) $batch->byproduct_quantity, 3) }}</dd></div>
                        <div><dt>Wastage</dt><dd class="numeric">{{ number_format((float) $batch->wastage_quantity, 3) }}</dd></div>
                        <div><dt>Packing</dt><dd>{{ $batch->packing_mode !== 'loose' ? $batch->bag_count.'x '.number_format((float) $batch->bag_weight, 0).' KG' : 'Loose' }}</dd></div>
                        <div><dt>Dal</dt><dd>{{ $batch->has_milling ? number_format((float) $batch->dal_quantity, 3) : '—' }}</dd></div>
                    </dl>
                    <div class="cleaning-mobile-actions">
                        <a href="{{ route('stock.cleanings.show', $batch) }}" class="btn btn-outline btn-sm">View Details</a>
                        @if ($batch->isPending() || auth()->user()?->isSuperAdmin())
                            <a href="{{ route('stock.cleanings.edit', $batch) }}" class="btn btn-primary btn-sm">Edit</a>
                        @endif
                    </div>
                </article>
            @empty
                <div class="table-empty-cell">No cleaning batches recorded yet. Click "New Cleaning Batch" to start.</div>
            @endforelse
        </div>

        @include('stock.partials.pagination', ['paginator' => $batches])
    </section>
@endsection
