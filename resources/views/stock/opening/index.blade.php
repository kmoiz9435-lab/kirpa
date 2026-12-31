@extends('layouts.admin')

@section('title', 'Opening Stock — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Add opening stock for multiple products')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Opening Stock (Multi-Row)" subtitle="Add opening stock for multiple products row-by-row into a selected warehouse.">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('warehouses.index') }}" class="btn btn-outline">Warehouses</a>
                <a href="{{ route('stock.current') }}" class="btn btn-outline">Current Stock</a>
                <a href="{{ route('stock.dashboard') }}" class="btn btn-outline">Stock Dashboard</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <section class="card stock-card" aria-label="Opening stock multi-row form">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Add Opening Stock</h2>
                <p class="card-subtitle">Select warehouse and add as many product rows as needed.</p>
            </div>
        </div>
        <div class="card-body" style="padding: 20px;">
            <form method="POST" action="{{ route('stock.opening.store') }}" id="openingStockForm">
                @csrf

                <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 16px; margin-bottom: 18px;">
                    <div class="form-field">
                        <label for="warehouse_id" class="form-label">Warehouse <span class="required">*</span></label>
                        <select id="warehouse_id" name="warehouse_id" class="form-control" required>
                            @foreach ($warehouses as $wh)
                                <option value="{{ $wh->id }}" @selected((int) old('warehouse_id', $defaultWarehouse->id) === $wh->id)>
                                    {{ $wh->name }} ({{ $wh->code }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="batch_note" class="form-label">Batch Note (optional)</label>
                        <input type="text" id="batch_note" name="note" class="form-control" value="{{ old('note') }}" maxlength="255" placeholder="e.g. Initial godown count">
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="data-table stock-table" id="openingRowsTable">
                        <thead>
                            <tr>
                                <th scope="col" style="width: 48px;">#</th>
                                <th scope="col">Product <span class="required">*</span></th>
                                <th scope="col" style="width: 140px;">Lot No</th>
                                <th scope="col" class="text-right" style="width: 130px;">Current Stock</th>
                                <th scope="col" style="width: 150px;">Purchase Price</th>
                                <th scope="col" style="width: 160px;">Opening Qty <span class="required">*</span></th>
                                <th scope="col">Row Note (optional)</th>
                                <th scope="col" style="width: 60px;">&nbsp;</th>
                            </tr>
                        </thead>
                        <tbody id="openingRowsBody">
                            <tr class="js-opening-row">
                                <td class="js-row-num">1</td>
                                <td>
                                    <select name="items[0][product_id]" class="form-control js-opening-product" required>
                                        <option value="">Select product</option>
                                        @foreach ($products as $p)
                                            <option value="{{ $p->id }}" data-stock="{{ number_format((float) ($p->stock?->quantity ?? 0), 3, '.', '') }}" data-price="{{ number_format((float) ($p->purchase_price ?? 0), 2, '.', '') }}" data-unit="{{ $p->unit?->short_name ?? '' }}">
                                                {{ $p->product_name }} ({{ $p->sku }})
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <input type="text" name="items[0][lot_number]" class="form-control" maxlength="80" placeholder="e.g. LOT-001">
                                </td>
                                <td class="text-right numeric js-current-stock">—</td>
                                <td>
                                    <input type="number" name="items[0][purchase_price]" class="form-control js-opening-price" step="0.01" min="0" placeholder="0.00" inputmode="decimal">
                                </td>
                                <td>
                                    <input type="number" name="items[0][quantity]" class="form-control" step="0.001" min="0.001" required placeholder="0.000" inputmode="decimal">
                                </td>
                                <td>
                                    <input type="text" name="items[0][note]" class="form-control" maxlength="255" placeholder="Optional note">
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-danger js-remove-row" aria-label="Remove row">&times;</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 16px; gap: 12px; flex-wrap: wrap;">
                    <button type="button" class="btn btn-outline" id="addOpeningRowBtn">+ Add Product Row</button>
                    <button type="submit" class="btn btn-primary">Save Opening Stock</button>
                </div>
            </form>
        </div>
    </section>

    <section class="card stock-card" aria-label="Recent opening stock entries">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Recent Opening Stock Entries</h2>
                <p class="card-subtitle">Latest opening stock additions recorded in the ledger.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Product</th>
                        <th scope="col">Lot No</th>
                        <th scope="col" class="text-right">Quantity Added</th>
                        <th scope="col" class="text-right">Balance After</th>
                        <th scope="col">Note</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentOpenings as $m)
                        <tr>
                            <td class="numeric">{{ ($m->occurred_at ?? $m->created_at)?->format('d M Y H:i') }}</td>
                            <td>{{ $m->product?->product_name ?? '—' }}</td>
                            <td>{{ $m->lot?->lot_number ?? '—' }}</td>
                            <td class="text-right numeric"><strong>+{{ number_format((float) $m->quantity, 3) }}</strong> {{ $m->product?->unit?->short_name }}</td>
                            <td class="text-right numeric">{{ number_format((float) $m->balance_after, 3) }}</td>
                            <td>{{ $m->note ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="table-empty-cell">No opening stock entries recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tbody = document.getElementById('openingRowsBody');
    const addBtn = document.getElementById('addOpeningRowBtn');
    const templateRow = tbody.querySelector('.js-opening-row').cloneNode(true);

    function reindex() {
        tbody.querySelectorAll('.js-opening-row').forEach((row, idx) => {
            row.querySelector('.js-row-num').textContent = idx + 1;
            row.querySelectorAll('[name]').forEach(el => {
                el.name = el.name.replace(/items\[\d+\]/, 'items[' + idx + ']');
            });
        });
    }

    function bindRow(row) {
        const sel = row.querySelector('.js-opening-product');
        const stockCell = row.querySelector('.js-current-stock');
        const priceInput = row.querySelector('.js-opening-price');
        sel.addEventListener('change', function () {
            const opt = sel.options[sel.selectedIndex];
            if (!opt || !opt.value) {
                stockCell.textContent = '—';
                if (priceInput) priceInput.value = '';
                return;
            }
            stockCell.textContent = parseFloat(opt.dataset.stock || '0').toFixed(3) + (opt.dataset.unit ? ' ' + opt.dataset.unit : '');
            if (priceInput) {
                priceInput.value = opt.dataset.price || '0.00';
            }
        });
        row.querySelector('.js-remove-row').addEventListener('click', function () {
            if (tbody.querySelectorAll('.js-opening-row').length > 1) {
                row.remove();
                reindex();
            }
        });
    }

    tbody.querySelectorAll('.js-opening-row').forEach(bindRow);

    addBtn.addEventListener('click', function () {
        const clone = templateRow.cloneNode(true);
        clone.querySelectorAll('input').forEach(i => i.value = '');
        clone.querySelector('select').selectedIndex = 0;
        clone.querySelector('.js-current-stock').textContent = '—';
        tbody.appendChild(clone);
        bindRow(clone);
        reindex();
    });
});
</script>
@endpush
