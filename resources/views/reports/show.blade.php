@extends('layouts.admin')

@section('title', $title . ' — ProWave Technologies')
@section('page_title', 'Reports')
@section('page_subtitle', $title)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/reports.css') }}?v={{ filemtime(public_path('assets/css/reports.css')) }}">
@endpush

@section('content')
    <div class="report-toolbar-print">
        {{-- Printable company header (Step 12); hidden on screen, shown when printing --}}
        <div class="report-print-company no-screen">
            <x-company.header />
        </div>
        <x-admin.page-header :title="$title" :subtitle="$group . ' report'">
            <x-slot:actions>
                <a href="{{ route('reports.index') }}" class="btn btn-outline">← All Reports</a>
                <a href="{{ $exportUrl }}" class="btn btn-outline" data-no-print>Export CSV</a>
                <a href="{{ route('reports.pdf', array_merge(['report' => request()->route('report')], request()->query())) }}" class="btn btn-outline" data-no-print>Download PDF</a>
                <button type="button" class="btn btn-primary" onclick="window.print()" data-no-print>Print (A4)</button>
            </x-slot:actions>
        </x-admin.page-header>
    </div>

    @if (session('error'))
        <div class="report-flash report-flash-error">{{ session('error') }}</div>
    @endif

    @include('reports.partials.filters', [
        'period' => $range['period'] ?? 'this_month',
        'range' => $range,
        'filters' => $filters,
        'from' => $filters['from'] ?? null,
        'to' => $filters['to'] ?? null,
        'group' => $group,
        'report' => $report,
        'categories' => $categories,
        'products' => $products,
        'customers' => $customers,
        'suppliers' => $suppliers,
        'parties' => $parties,
        'brokers' => $brokers ?? [],
        'accounts' => $accounts,
        'paymentMethods' => $paymentMethods,
    ])

    <section class="card report-card-section" aria-label="{{ $title }}">
        <div class="card-header no-print">
            <div class="card-header-text">
                <h2 class="card-title">{{ $title }}</h2>
                <p class="card-subtitle">
                    {{ $range['label'] ?? '' }}
                    @if (! empty($filters['from']) || ! empty($filters['to'])) ({{ $filters['from'] ?? '…' }} → {{ $filters['to'] ?? '…' }}) @endif
                    @if (! empty($filters['search'])) · search: “{{ $filters['search'] }}” @endif
                </p>
            </div>
        </div>

        <div class="card-body">
            @if ($report === 'profit-and-loss')
                @php $pnl = $extra['pnl'] ?? $summary; @endphp
                @include('reports.partials.profit-and-loss', ['pnl' => $pnl])
            @elseif (($extra['needs_party'] ?? false))
                <x-admin.empty-state title="Select a party" description="Choose a party above to view this report." />
            @elseif (($extra['needs_broker'] ?? false))
                <x-admin.empty-state title="Select a broker" description="Choose a broker above to view this report." />
            @else
                {{-- Summary totals --}}
                @if (! empty($summary))
                    <div class="summary-strip" aria-label="Summary totals">
                        @php
                            $summaryLabels = [
                                'receivable' => 'Debit (Dr)',
                                'payable' => 'Credit (Cr)',
                                'total_receivable' => 'Total Debit (Dr)',
                                'total_payable' => 'Total Credit (Cr)',
                            ];
                        @endphp
                        @foreach ($summary as $key => $value)
                            @if (is_array($value) || is_object($value)) @continue @endif
                            <div class="summary-item">
                                <span class="summary-label">{{ $summaryLabels[$key] ?? ucwords(str_replace('_', ' ', $key)) }}</span>
                                <span class="summary-value">{{ is_bool($value) ? ($value ? 'Yes' : 'No') : (is_numeric($value) ? number_format((float) $value, 2) : $value) }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- Table --}}
                @php
                    $numericCols = [];
                    foreach ($columns as $ck => $cl) {
                        $numericCols[$ck] = collect($rows)->contains(fn ($r) => is_numeric($r[$ck] ?? null));
                    }
                @endphp
                <div class="table-responsive">
                    <table class="data-table report-table">
                        <thead>
                            <tr>
                                @foreach ($columns as $colKey => $colLabel)
                                    <th scope="col" class="{{ ($numericCols[$colKey] ?? false) ? 'text-right' : 'text-left' }}">{{ $colLabel }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $row)
                                <tr>
                                    @foreach ($columns as $colKey => $colLabel)
                                        @php
                                            $value = $row[$colKey] ?? null;
                                            $isNumCol = ($numericCols[$colKey] ?? false) || is_numeric($value);
                                        @endphp
                                        <td class="{{ $isNumCol ? 'text-right numeric' : 'text-left' }}">
                                            @if (is_bool($value))
                                                <span class="badge {{ $value ? 'badge-success' : 'badge-neutral' }}">{{ $value ? 'Yes' : 'No' }}</span>
                                            @elseif ($colKey === 'net' && is_numeric($value))
                                                {{ \App\Services\LedgerService::formatDrCr((float) $value) }}
                                            @elseif (is_numeric($value) && ! in_array($colKey, ['quantity','minimum_stock','balance_after','qty'], true))
                                                {{ number_format((float) $value, 2) }}
                                            @elseif (is_numeric($value) && in_array($colKey, ['quantity','minimum_stock','balance_after','qty'], true))
                                                {{ number_format((float) $value, 3) }}
                                            @elseif ($colKey === 'payment_status' || $colKey === 'status' || $colKey === 'direction' || $colKey === 'type')
                                                @if (in_array($value, ['paid','completed','in','active','In'], true))
                                                    <span class="status-badge status-paid">{{ $value }}</span>
                                                @elseif (in_array($value, ['unpaid','out','Out','low','out_of_stock'], true))
                                                    <span class="status-badge status-unpaid">{{ $value }}</span>
                                                @elseif ($value === 'partial')
                                                    <span class="status-badge status-partial">{{ $value }}</span>
                                                @else
                                                    <span class="status-badge">{{ $value }}</span>
                                                @endif
                                            @else
                                                {{ $value === '' || $value === null ? '—' : $value }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr><td colspan="{{ max(1, count($columns)) }}" class="table-empty-cell">
                                    <x-admin.empty-state title="No records" description="No matching data for this report and filter." />
                                </td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Pagination --}}
                @if ($paginator)
                    <div class="report-pagination no-print">{{ $paginator->withQueryString()->links() }}</div>
                @endif
            @endif
        </div>
    </section>

    <p class="report-footnote no-print">
        Data is derived from existing ProWave Technologies records. Cancelled sales/purchases are excluded. Stock value uses weighted-average cost (never sale price).
    </p>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/reports.js') }}" defer></script>
@endpush
