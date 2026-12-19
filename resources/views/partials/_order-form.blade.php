@props([
    'action',
    'cancelUrl',
    'partyLabel' => 'Party',
    'dateField' => 'expected_date',
    'dateLabel' => 'Expected Date',
    'parties',
    'brokers',
    'products',
    'submitLabel' => 'Save Order',
])

<form method="POST" action="{{ $action }}" id="orderForm">
    @csrf

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul style="margin: 0; padding-left: 18px;">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div style="display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 18px;">
        <div class="form-field">
            <label for="party_id" class="form-label">{{ $partyLabel }} <span class="required">*</span></label>
            <select id="party_id" name="party_id" class="form-control" required>
                <option value="">Select {{ strtolower($partyLabel) }}</option>
                @foreach ($parties as $party)
                    <option value="{{ $party->id }}" @selected((int) old('party_id') === $party->id)>
                        {{ $party->party_name }} ({{ $party->party_code }})
                    </option>
                @endforeach
            </select>
        </div>

        <div class="form-field">
            <label for="broker_id" class="form-label">Broker (optional)</label>
            <select id="broker_id" name="broker_id" class="form-control">
                <option value="">No broker</option>
                @foreach ($brokers as $broker)
                    <option value="{{ $broker->id }}" @selected((int) old('broker_id') === $broker->id)>
                        {{ $broker->broker_name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="form-field">
            <label for="order_date" class="form-label">Order Date <span class="required">*</span></label>
            <input type="date" id="order_date" name="order_date" class="form-control" value="{{ old('order_date', now()->toDateString()) }}" required>
        </div>

        <div class="form-field">
            <label for="{{ $dateField }}" class="form-label">{{ $dateLabel }}</label>
            <input type="date" id="{{ $dateField }}" name="{{ $dateField }}" class="form-control" value="{{ old($dateField) }}">
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th scope="col" style="width: 48px;">#</th>
                    <th scope="col">Product <span class="required">*</span></th>
                    <th scope="col" style="width: 140px;">Unit</th>
                    <th scope="col" style="width: 150px;">Quantity <span class="required">*</span></th>
                    <th scope="col" style="width: 150px;">Unit Price <span class="required">*</span></th>
                    <th scope="col" class="text-right" style="width: 140px;">Line Total</th>
                    <th scope="col" style="width: 60px;">&nbsp;</th>
                </tr>
            </thead>
            <tbody id="orderRowsBody">
                <tr class="js-order-row">
                    <td class="js-row-num">1</td>
                    <td>
                        <select name="items[0][product_id]" class="form-control js-order-product" required>
                            <option value="">Select product</option>
                            @foreach ($products as $p)
                                <option value="{{ $p->id }}" data-unit-id="{{ $p->unit_id }}" data-unit-name="{{ $p->unit?->short_name ?? '' }}">
                                    {{ $p->product_name }} ({{ $p->sku }}) — Stock: {{ number_format((float) ($p->stock?->quantity ?? 0), 3) }}
                                </option>
                            @endforeach
                        </select>
                    </td>
                    <td>
                        <input type="hidden" name="items[0][unit_id]" class="js-order-unit-id">
                        <input type="text" class="form-control form-control-static js-order-unit-name" readonly value="—">
                    </td>
                    <td>
                        <input type="number" name="items[0][quantity]" class="form-control js-order-qty" step="0.001" min="0.001" required placeholder="0.000" inputmode="decimal">
                    </td>
                    <td>
                        <input type="number" name="items[0][unit_price]" class="form-control js-order-price" step="0.01" min="0" required placeholder="0.00" inputmode="decimal">
                    </td>
                    <td class="text-right numeric js-order-line-total">0.00</td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-danger js-remove-order-row" aria-label="Remove row">&times;</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <div style="display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 14px; margin-top: 16px; align-items: end;">
        <div class="form-field">
            <label for="notes" class="form-label">Notes (optional)</label>
            <input type="text" id="notes" name="notes" class="form-control" value="{{ old('notes') }}" maxlength="1000" placeholder="Terms / delivery instructions...">
        </div>
        <div class="form-field">
            <label for="discount_type" class="form-label">Discount Type</label>
            <select id="discount_type" name="discount_type" class="form-control">
                <option value="fixed" @selected(old('discount_type', 'fixed') === 'fixed')>Fixed</option>
                <option value="percent" @selected(old('discount_type') === 'percent')>Percent (%)</option>
            </select>
        </div>
        <div class="form-field">
            <label for="discount_value" class="form-label">Discount</label>
            <input type="number" id="discount_value" name="discount_value" class="form-control" value="{{ old('discount_value', 0) }}" step="0.01" min="0" inputmode="decimal">
        </div>
        <div class="form-field">
            <span class="form-label">Order Grand Total</span>
            <div class="form-control form-control-static" id="orderGrandTotal">0.00</div>
        </div>
    </div>

    <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 18px; padding-top: 16px; border-top: 1px solid var(--border-color, #e2e8f0); gap: 12px;">
        <button type="button" class="btn btn-outline" id="addOrderRowBtn">+ Add Item Row</button>
        <div style="display: flex; gap: 10px;">
            <a href="{{ $cancelUrl }}" class="btn btn-outline">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $submitLabel }}</button>
        </div>
    </div>
</form>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tbody = document.getElementById('orderRowsBody');
    const addBtn = document.getElementById('addOrderRowBtn');
    const discType = document.getElementById('discount_type');
    const discVal = document.getElementById('discount_value');
    const grandTotalEl = document.getElementById('orderGrandTotal');
    const templateRow = tbody.querySelector('.js-order-row').cloneNode(true);

    function recalc() {
        let sub = 0;
        tbody.querySelectorAll('.js-order-row').forEach(row => {
            const q = parseFloat(row.querySelector('.js-order-qty').value || '0') || 0;
            const p = parseFloat(row.querySelector('.js-order-price').value || '0') || 0;
            const line = q * p;
            row.querySelector('.js-order-line-total').textContent = line.toFixed(2);
            sub += line;
        });
        const dv = parseFloat(discVal.value || '0') || 0;
        const da = discType.value === 'percent' ? (sub * Math.min(100, dv) / 100) : Math.min(sub, dv);
        grandTotalEl.textContent = Math.max(0, sub - da).toFixed(2);
    }

    function reindex() {
        tbody.querySelectorAll('.js-order-row').forEach((row, idx) => {
            row.querySelector('.js-row-num').textContent = idx + 1;
            row.querySelectorAll('[name]').forEach(el => {
                el.name = el.name.replace(/items\[\d+\]/, 'items[' + idx + ']');
            });
        });
    }

    function bindRow(row) {
        const sel = row.querySelector('.js-order-product');
        const unitId = row.querySelector('.js-order-unit-id');
        const unitName = row.querySelector('.js-order-unit-name');
        sel.addEventListener('change', function () {
            const opt = sel.options[sel.selectedIndex];
            unitId.value = opt?.dataset.unitId || '';
            unitName.value = opt?.dataset.unitName || '—';
        });
        row.querySelector('.js-order-qty').addEventListener('input', recalc);
        row.querySelector('.js-order-price').addEventListener('input', recalc);
        row.querySelector('.js-remove-order-row').addEventListener('click', function () {
            if (tbody.querySelectorAll('.js-order-row').length > 1) {
                row.remove();
                reindex();
                recalc();
            }
        });
    }

    tbody.querySelectorAll('.js-order-row').forEach(bindRow);
    discType.addEventListener('change', recalc);
    discVal.addEventListener('input', recalc);

    addBtn.addEventListener('click', function () {
        const clone = templateRow.cloneNode(true);
        clone.querySelectorAll('input').forEach(i => i.value = i.classList.contains('js-order-unit-name') ? '—' : '');
        clone.querySelector('select').selectedIndex = 0;
        clone.querySelector('.js-order-line-total').textContent = '0.00';
        tbody.appendChild(clone);
        bindRow(clone);
        reindex();
    });
});
</script>
@endpush
