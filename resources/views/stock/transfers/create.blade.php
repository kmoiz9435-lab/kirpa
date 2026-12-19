@extends('layouts.admin')

@section('title', 'New Stock Transfer — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Transfer stock between warehouses')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="New Warehouse Stock Transfer" subtitle="Select source &amp; destination warehouses and add products to transfer.">
        <x-slot:actions>
            <a href="{{ route('stock.transfers.index') }}" class="btn btn-outline">&larr; Transfer History</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card stock-card" aria-label="Stock transfer form">
        <div class="card-body" style="padding: 20px;">
            @include('stock.partials.flash')

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    <ul style="margin: 0; padding-left: 18px;">
                        @foreach ($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('stock.transfers.store') }}" id="stockTransferForm">
                @csrf

                <div style="display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 18px;">
                    <div class="form-field">
                        <label for="transfer_date" class="form-label">Transfer Date <span class="required">*</span></label>
                        <input type="date" id="transfer_date" name="transfer_date" class="form-control" value="{{ old('transfer_date', now()->toDateString()) }}" required>
                    </div>

                    <div class="form-field">
                        <label for="from_warehouse_id" class="form-label">From Warehouse <span class="required">*</span></label>
                        <select id="from_warehouse_id" name="from_warehouse_id" class="form-control" required>
                            @foreach ($warehouses as $wh)
                                <option value="{{ $wh->id }}" @selected((int) old('from_warehouse_id') === $wh->id)>{{ $wh->name }} ({{ $wh->code }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="to_warehouse_id" class="form-label">To Warehouse <span class="required">*</span></label>
                        <select id="to_warehouse_id" name="to_warehouse_id" class="form-control" required>
                            <option value="">Select destination</option>
                            @foreach ($warehouses as $wh)
                                <option value="{{ $wh->id }}" @selected((int) old('to_warehouse_id') === $wh->id)>{{ $wh->name }} ({{ $wh->code }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="notes" class="form-label">Notes (optional)</label>
                        <input type="text" id="notes" name="notes" class="form-control" value="{{ old('notes') }}" maxlength="1000" placeholder="Vehicle / remarks...">
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="data-table stock-table">
                        <thead>
                            <tr>
                                <th scope="col" style="width: 48px;">#</th>
                                <th scope="col">Product <span class="required">*</span></th>
                                <th scope="col" class="text-right" style="width: 150px;">Avail. in Source</th>
                                <th scope="col" style="width: 180px;">Transfer Qty <span class="required">*</span></th>
                                <th scope="col" style="width: 60px;">&nbsp;</th>
                            </tr>
                        </thead>
                        <tbody id="transferRowsBody">
                            <tr class="js-transfer-row">
                                <td class="js-row-num">1</td>
                                <td>
                                    <select name="items[0][product_id]" class="form-control js-transfer-product" required>
                                        <option value="">Select product</option>
                                        @foreach ($products as $p)
                                            <option value="{{ $p->id }}" data-unit="{{ $p->unit?->short_name ?? '' }}">
                                                {{ $p->product_name }} ({{ $p->sku }})
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="text-right numeric js-source-avail">—</td>
                                <td>
                                    <input type="number" name="items[0][quantity]" class="form-control" step="0.001" min="0.001" required placeholder="0.000" inputmode="decimal">
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-danger js-remove-row" aria-label="Remove row">&times;</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 16px; gap: 12px; flex-wrap: wrap;">
                    <button type="button" class="btn btn-outline" id="addTransferRowBtn">+ Add Product Row</button>
                    <button type="submit" class="btn btn-primary">Complete Transfer</button>
                </div>
            </form>
        </div>
    </section>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const stockMap = @json($stockMap);
    const fromSelect = document.getElementById('from_warehouse_id');
    const tbody = document.getElementById('transferRowsBody');
    const addBtn = document.getElementById('addTransferRowBtn');
    const templateRow = tbody.querySelector('.js-transfer-row').cloneNode(true);

    function refreshRowAvail(row) {
        const sel = row.querySelector('.js-transfer-product');
        const cell = row.querySelector('.js-source-avail');
        const whId = fromSelect.value;
        const pId = sel.value;
        if (!whId || !pId) {
            cell.textContent = '—';
            return;
        }
        const avail = (stockMap[whId] && stockMap[whId][pId]) ? parseFloat(stockMap[whId][pId]) : 0;
        const unit = sel.options[sel.selectedIndex]?.dataset.unit || '';
        cell.textContent = avail.toFixed(3) + (unit ? ' ' + unit : '');
    }

    function reindex() {
        tbody.querySelectorAll('.js-transfer-row').forEach((row, idx) => {
            row.querySelector('.js-row-num').textContent = idx + 1;
            row.querySelectorAll('[name]').forEach(el => {
                el.name = el.name.replace(/items\[\d+\]/, 'items[' + idx + ']');
            });
        });
    }

    function bindRow(row) {
        row.querySelector('.js-transfer-product').addEventListener('change', () => refreshRowAvail(row));
        row.querySelector('.js-remove-row').addEventListener('click', function () {
            if (tbody.querySelectorAll('.js-transfer-row').length > 1) {
                row.remove();
                reindex();
            }
        });
    }

    fromSelect.addEventListener('change', () => {
        tbody.querySelectorAll('.js-transfer-row').forEach(refreshRowAvail);
    });
    tbody.querySelectorAll('.js-transfer-row').forEach(bindRow);

    addBtn.addEventListener('click', function () {
        const clone = templateRow.cloneNode(true);
        clone.querySelectorAll('input').forEach(i => i.value = '');
        clone.querySelector('select').selectedIndex = 0;
        clone.querySelector('.js-source-avail').textContent = '—';
        tbody.appendChild(clone);
        bindRow(clone);
        reindex();
    });
});
</script>
@endpush
