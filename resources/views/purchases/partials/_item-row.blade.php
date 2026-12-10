@php
    $rowProductId = $item?->product_id ? (int) $item->product_id : null;
    $rowProduct = $rowProductId ? ($productsById[$rowProductId] ?? null) : null;
    $fallbackProduct = ($item instanceof \App\Models\PurchaseItem) ? $item->product : null;
    $rowProductLabel = $rowProduct
        ? $rowProduct['label']
        : ($fallbackProduct ? ($fallbackProduct->product_name . ($fallbackProduct->sku ? ' (' . $fallbackProduct->sku . ')' : '')) : '');
    $rowUnits = $rowProduct['units'] ?? [];
    $rowUnitId = $item?->unit_id ? (int) $item->unit_id : ($rowProduct['unit_id'] ?? null);
    $rowUnitName = $item?->unit_name ?? ($rowProduct['unit_name'] ?? '');
    $rowQty = $item?->quantity ?? 3200;
    $rowPrice = $item?->purchase_price ?? 0;
    $rowDiscount = $item?->discount ?? 0;
    $rowTotal = isset($item->total)
        ? (float) $item->total
        : max(0, ((float) $rowQty * (float) $rowPrice) - (float) $rowDiscount);
@endphp
<tr class="js-item-row" data-index="{{ $index }}">
    <td class="excel-rownum js-row-num">{{ is_numeric($index) ? ((int) $index + 1) : 1 }}</td>
    <td class="excel-cell-product">
        <div class="excel-product-box">
            <input type="search"
                   class="form-control excel-input js-product-search"
                   value="{{ $rowProductLabel }}"
                   placeholder="Search name, SKU or barcode..."
                   autocomplete="off"
                   aria-label="Product">
            <input type="hidden"
                   name="items[{{ $index }}][product_id]"
                   class="js-product-id"
                   value="{{ $rowProductId ?? '' }}">
        </div>
    </td>
    <td>
        <select name="items[{{ $index }}][unit_id]"
                class="form-control excel-input js-unit-select"
                aria-label="Unit">
            @if ($rowUnits !== [])
                @foreach ($rowUnits as $u)
                    <option value="{{ $u['id'] }}"
                            data-unit-name="{{ $u['name'] }}"
                            data-factor="{{ $u['factor'] }}"
                            @selected((int) $rowUnitId === (int) $u['id'])>{{ $u['short'] ?: $u['name'] }}</option>
                @endforeach
            @elseif ($rowUnitName !== '')
                <option value="{{ $rowUnitId ?? '' }}" data-unit-name="{{ $rowUnitName }}" selected>{{ $rowUnitName }}</option>
            @else
                <option value="">Unit</option>
            @endif
        </select>
        <input type="hidden" name="items[{{ $index }}][unit_name]" class="js-unit-name" value="{{ $rowUnitName }}">
    </td>
    <td>
        <input type="number" name="items[{{ $index }}][quantity]" class="form-control excel-input excel-num js-qty"
               value="{{ $rowQty }}" step="0.001" min="0.001" required inputmode="decimal" aria-label="Quantity">
    </td>
    <td>
        <input type="number" name="items[{{ $index }}][purchase_price]" class="form-control excel-input excel-num js-price"
               value="{{ $rowPrice }}" step="0.01" min="0" required inputmode="decimal" aria-label="Purchase price">
    </td>
    <td>
        <input type="number" name="items[{{ $index }}][discount]" class="form-control excel-input excel-num js-discount"
               value="{{ $rowDiscount }}" step="0.01" min="0" inputmode="decimal" aria-label="Item discount">
    </td>
    <td class="text-right numeric excel-cell-total">
        <span class="excel-total-box js-line-total">{{ number_format($rowTotal, 2) }}</span>
    </td>
    <td class="text-center">
        <button type="button" class="btn btn-sm btn-danger excel-remove-btn js-remove-item" aria-label="Remove product row">&times;</button>
    </td>
</tr>
