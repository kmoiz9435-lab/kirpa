@extends('layouts.admin')

@section('title', $warehouse->name.' Stock — ProWave Technologies')
@section('page_title', 'Warehouses')
@section('page_subtitle', $warehouse->name.' ('.$warehouse->code.')')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header :title="$warehouse->name" :subtitle="($warehouse->location ?: 'Warehouse inventory').' · Code: '.$warehouse->code">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('stock.transfers.create') }}" class="btn btn-primary">Transfer Stock</a>
                <a href="{{ route('stock.opening.index') }}" class="btn btn-outline">+ Opening Stock</a>
                <a href="{{ route('warehouses.index') }}" class="btn btn-outline">&larr; All Warehouses</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card stock-card" aria-label="Warehouse stock">
        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">Lot #</th>
                        <th scope="col">SKU</th>
                        <th scope="col">Category</th>
                        <th scope="col">Unit</th>
                        <th scope="col" class="text-right">Quantity in Warehouse</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($stocks as $row)
                        @php($product = $row['product'])
                        <tr>
                            <td><a href="{{ route('stock.products.show', $row['product_id']) }}" class="record-name">{{ $product?->product_name ?? '—' }}</a></td>
                            <td>
                                @if (!empty($row['lots']))
                                    @php($realLotCount = collect($row['lots'])->where('lot_number', '!=', 'Without Lot')->count())
                                    <button type="button"
                                            class="btn btn-sm"
                                            style="background:#2563eb; color:#fff; border:1px solid #1d4ed8; border-radius:5px; padding:2px 8px; font-size:0.72rem; line-height:1.2; font-weight:600; white-space:nowrap; cursor:pointer;"
                                            onclick='openLotsModal(@json($product?->product_name ?? "Product"), @json($row["lots"]))'>
                                        Lots ({{ $realLotCount }})
                                    </button>
                                @else
                                    —
                                @endif
                            </td>
                            <td><code class="record-code">{{ $product?->sku ?? '—' }}</code></td>
                            <td>{{ $product?->category?->category_name ?? '—' }}</td>
                            <td>{{ $product?->unit?->short_name ?? '—' }}</td>
                            <td class="text-right numeric"><strong>{{ number_format((float) $row['total_quantity'], 3) }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="table-empty-cell">No stock in this warehouse yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div id="lotsModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.55); z-index:1050; align-items:center; justify-content:center; padding:16px;">
        <div style="background:#fff; border-radius:12px; width:100%; max-width:480px; box-shadow:0 20px 45px rgba(15,23,42,0.22); overflow:hidden;">
            <div style="display:flex; align-items:center; justify-content:space-between; padding:14px 20px; border-bottom:1px solid #e2e8f0; background:#f8fafc;">
                <h5 id="lotsModalTitle" style="margin:0; font-size:1rem; font-weight:600; color:#0f172a;">Product Lots</h5>
                <button type="button" onclick="closeLotsModal()" style="background:none; border:none; font-size:1.35rem; color:#64748b; cursor:pointer; line-height:1; padding:0 4px;">&times;</button>
            </div>
            <div style="padding:16px 20px; max-height:60vh; overflow-y:auto; overflow-x:hidden;">
                <table style="width:100%; border-collapse:collapse; table-layout:fixed;">
                    <thead>
                        <tr style="border-bottom:1px solid #e2e8f0;">
                            <th style="text-align:left; padding:8px 10px; font-size:0.75rem; font-weight:600; text-transform:uppercase; letter-spacing:0.04em; color:#64748b;">Lot #</th>
                            <th style="text-align:right; padding:8px 10px; font-size:0.75rem; font-weight:600; text-transform:uppercase; letter-spacing:0.04em; color:#64748b;">Quantity</th>
                        </tr>
                    </thead>
                    <tbody id="lotsModalBody"></tbody>
                </table>
            </div>
            <div style="padding:12px 20px; border-top:1px solid #e2e8f0; background:#f8fafc; text-align:right;">
                <button type="button" class="btn btn-outline btn-sm" onclick="closeLotsModal()">Close</button>
            </div>
        </div>
    </div>

    <script>
        function openLotsModal(productName, lots) {
            document.getElementById('lotsModalTitle').textContent = productName + ' — Lots';
            const tbody = document.getElementById('lotsModalBody');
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

                const tdQty = document.createElement('td');
                tdQty.style.cssText = 'padding:10px; text-align:right; font-variant-numeric:tabular-nums; font-weight:600; color:#0f172a;';
                tdQty.textContent = Number(lot.quantity).toFixed(3);

                tr.appendChild(tdLot);
                tr.appendChild(tdQty);
                tbody.appendChild(tr);
            });
            document.getElementById('lotsModal').style.display = 'flex';
        }

        function closeLotsModal() {
            document.getElementById('lotsModal').style.display = 'none';
        }

        document.getElementById('lotsModal').addEventListener('click', function (e) {
            if (e.target === this) {
                closeLotsModal();
            }
        });
    </script>
@endsection
