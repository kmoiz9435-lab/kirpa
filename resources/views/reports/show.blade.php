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
                                        <td class="{{ $colKey === 'lots' ? 'text-center' : ($isNumCol ? 'text-right numeric' : 'text-left') }}" style="{{ $colKey === 'lots' ? 'white-space:nowrap;' : '' }}">
                                            @if (is_bool($value))
                                                <span class="badge {{ $value ? 'badge-success' : 'badge-neutral' }}">{{ $value ? 'Yes' : 'No' }}</span>
                                            @elseif ($colKey === 'lots' && is_array($value))
                                                @if (count($value) > 0)
                                                    @php($realLotCount = collect($value)->where('lot_number', '!=', 'Without Lot')->count())
                                                    <button type="button"
                                                            class="btn btn-sm"
                                                            style="background:#2563eb; color:#fff; border:1px solid #1d4ed8; border-radius:5px; padding:2px 8px; font-size:0.72rem; line-height:1.2; font-weight:600; white-space:nowrap; cursor:pointer;"
                                                            onclick='openReportLotsModal(@json($row["product"] ?? $row["name"] ?? "Product"), @json($value))'>
                                                        Lots ({{ $realLotCount }})
                                                    </button>
                                                @else
                                                    —
                                                @endif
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

    <div id="reportLotsModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.55); z-index:1050; align-items:center; justify-content:center; padding:16px;">
        <div style="background:#fff; border-radius:12px; width:100%; max-width:640px; box-shadow:0 20px 45px rgba(15,23,42,0.22); overflow:hidden;">
            <div style="display:flex; align-items:center; justify-content:space-between; padding:14px 20px; border-bottom:1px solid #e2e8f0; background:#f8fafc;">
                <h5 id="reportLotsModalTitle" style="margin:0; font-size:1rem; font-weight:600; color:#0f172a;">Product Lots</h5>
                <button type="button" onclick="closeReportLotsModal()" style="background:none; border:none; font-size:1.35rem; color:#64748b; cursor:pointer; line-height:1; padding:0 4px;">&times;</button>
            </div>
            <div style="padding:16px 20px; max-height:65vh; overflow-y:auto; overflow-x:hidden;">
                <table style="width:100%; border-collapse:collapse; table-layout:fixed;">
                    <thead id="reportLotsModalHead">
                        <tr style="border-bottom:1px solid #e2e8f0;">
                            <th style="text-align:left; padding:8px 10px; font-size:0.75rem; font-weight:600; text-transform:uppercase; color:#64748b;">Lot #</th>
                            <th style="text-align:right; padding:8px 10px; font-size:0.75rem; font-weight:600; text-transform:uppercase; color:#64748b;">Opening</th>
                            <th style="text-align:right; padding:8px 10px; font-size:0.75rem; font-weight:600; text-transform:uppercase; color:#64748b;">Total In</th>
                            <th style="text-align:right; padding:8px 10px; font-size:0.75rem; font-weight:600; text-transform:uppercase; color:#64748b;">Total Out</th>
                            <th style="text-align:right; padding:8px 10px; font-size:0.75rem; font-weight:600; text-transform:uppercase; color:#64748b;">Current Stock</th>
                            <th style="text-align:right; padding:8px 10px; font-size:0.75rem; font-weight:600; text-transform:uppercase; color:#64748b;">Stock Value</th>
                        </tr>
                    </thead>
                    <tbody id="reportLotsModalBody"></tbody>
                </table>
            </div>
            <div style="padding:12px 20px; border-top:1px solid #e2e8f0; background:#f8fafc; text-align:right;">
                <button type="button" class="btn btn-outline btn-sm" onclick="closeReportLotsModal()">Close</button>
            </div>
        </div>
    </div>

    <script>
        function openReportLotsModal(productName, lots) {
            const isSales = lots.length > 0 && lots[0].grand_total !== undefined;
            document.getElementById('reportLotsModalTitle').textContent = productName + (isSales ? ' — Lot-wise Sales' : ' — Lot-wise Movement');

            const thead = document.getElementById('reportLotsModalHead');
            const cols = isSales
                ? ['Lot #', 'Qty', 'Subtotal', 'Discount', 'Grand Total']
                : ['Lot #', 'Opening', 'Total In', 'Total Out', 'Current Stock', 'Stock Value'];
            thead.innerHTML = '<tr style="border-bottom:1px solid #e2e8f0;">' + cols.map(function (c, i) {
                return '<th style="text-align:' + (i === 0 ? 'left' : 'right') + '; padding:8px 10px; font-size:0.75rem; font-weight:600; text-transform:uppercase; color:#64748b;">' + c + '</th>';
            }).join('') + '</tr>';

            const tbody = document.getElementById('reportLotsModalBody');
            tbody.innerHTML = '';
            lots.forEach(function (lot) {
                const tr = document.createElement('tr');
                tr.style.borderBottom = '1px solid #f1f5f9';

                const tdLot = document.createElement('td');
                tdLot.style.padding = '10px';
                const badge = document.createElement('span');
                badge.textContent = lot.lot_number;
                badge.style.cssText = 'display:inline-block; padding:3px 9px; font-size:0.82rem; font-weight:600; background:#f1f5f9; color:#1e293b; border:1px solid #cbd5e1; border-radius:6px;';
                tdLot.appendChild(badge);
                tr.appendChild(tdLot);

                const cells = isSales
                    ? [
                        { val: Number(lot.qty).toFixed(3), bold: false },
                        { val: Number(lot.subtotal).toFixed(2), bold: false },
                        { val: Number(lot.discount).toFixed(2), bold: false },
                        { val: Number(lot.grand_total).toFixed(2), bold: true },
                    ]
                    : [
                        { val: Number(lot.opening ?? 0).toFixed(3), bold: false },
                        { val: Number(lot.total_in).toFixed(3), bold: false },
                        { val: Number(lot.total_out).toFixed(3), bold: false },
                        { val: Number(lot.current_stock).toFixed(3), bold: true },
                        { val: Number(lot.stock_value).toFixed(2), bold: true },
                    ];

                cells.forEach(function (col) {
                    const td = document.createElement('td');
                    td.style.cssText = 'padding:10px; text-align:right; font-variant-numeric:tabular-nums; color:#0f172a;' + (col.bold ? ' font-weight:600;' : '');
                    td.textContent = col.val;
                    tr.appendChild(td);
                });

                tbody.appendChild(tr);
            });
            document.getElementById('reportLotsModal').style.display = 'flex';
        }

        function closeReportLotsModal() {
            document.getElementById('reportLotsModal').style.display = 'none';
        }

        document.getElementById('reportLotsModal').addEventListener('click', function (e) {
            if (e.target === this) {
                closeReportLotsModal();
            }
        });
    </script>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/reports.js') }}" defer></script>
@endpush
