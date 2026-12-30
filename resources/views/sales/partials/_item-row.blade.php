@php
    $rowProductId = $item?->product_id ? (int) $item->product_id : null;
    $rowProduct = $rowProductId ? ($productsById[$rowProductId] ?? null) : null;
    $fallbackProduct = ($item instanceof \App\Models\SaleItem) ? $item->product : null;
    $rowProductLabel = $rowProduct
        ? $rowProduct['label']
        : ($fallbackProduct ? ($fallbackProduct->product_name . ($fallbackProduct->sku ? ' (' . $fallbackProduct->sku . ')' : '')) : '');
    $rowUnits = $rowProduct['units'] ?? [];
    $rowUnitId = $item?->unit_id ? (int) $item->unit_id : ($rowProduct['unit_id'] ?? null);
    $rowUnitName = $item?->unit_name ?? ($rowProduct['unit_name'] ?? '');
    $rowQty = $item?->quantity ?? 3200;
    $rowGrossWt = $item?->gross_weight;
    $rowTareWt = $item?->tare_weight;
    $rowClaimWt = $item?->claim_weight;
    $rowNetWt = $item?->net_weight;
    $rowRateType = $item?->rate_type ?? 'kg';
    $rowClaimRate = $item?->claim_rate ?? 0;
    $rowPrice = $item?->sale_price ?? 0;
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
        @php
            $rowLotId = old("items.$index.lot_id", data_get($item ?? [], 'lot_id'));
            $availableLots = \App\Models\WarehouseStock::query()
                ->with('lot')
                ->whereNotNull('lot_id')
                ->where('quantity', '>', 0)
                ->when($rowProductId, fn ($q) => $q->where('product_id', $rowProductId))
                ->get();
        @endphp
        <select name="items[{{ $index }}][lot_id]"
                class="form-control excel-input js-lot-select"
                aria-label="Lot Number">
            <option value="">— No Lot —</option>
            @foreach ($availableLots as $ws)
                @if ($ws->lot)
                    <option value="{{ $ws->lot_id }}" @selected((int) $rowLotId === (int) $ws->lot_id)>
                        {{ $ws->lot->lot_number }} ({{ number_format((float) $ws->quantity, 3) }})
                    </option>
                @endif
            @endforeach
        </select>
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
        <input type="number" name="items[{{ $index }}][gross_weight]" class="form-control excel-input excel-num js-gross-wt"
               value="{{ $rowGrossWt }}" step="0.001" min="0" inputmode="decimal" aria-label="Gross weight" placeholder="0">
    </td>
    <td>
        <input type="number" name="items[{{ $index }}][tare_weight]" class="form-control excel-input excel-num js-tare-wt"
               value="{{ $rowTareWt }}" step="0.001" min="0" inputmode="decimal" aria-label="Tare weight" placeholder="0">
    </td>
    <td>
        <input type="number" name="items[{{ $index }}][claim_weight]" class="form-control excel-input excel-num js-claim-wt"
               value="{{ $rowClaimWt }}" step="0.001" min="0" inputmode="decimal" aria-label="Claim weight" placeholder="0">
    </td>
    <td>
        <input type="number" name="items[{{ $index }}][net_weight]" class="form-control excel-input excel-num js-net-wt"
               value="{{ $rowNetWt }}" step="0.001" min="0" inputmode="decimal" aria-label="Net weight" readonly placeholder="Auto">
    </td>
    <td>
        <select name="items[{{ $index }}][rate_type]" class="form-control excel-input js-rate-type" aria-label="Rate type">
            <option value="kg" @selected($rowRateType === 'kg')>Per Kg</option>
            <option value="40kg" @selected($rowRateType === '40kg')>40 Kg</option>
        </select>
    </td>
    <td>
        <input type="number" name="items[{{ $index }}][sale_price]" class="form-control excel-input excel-num js-price"
               value="{{ $rowPrice }}" step="0.01" min="0" required inputmode="decimal" aria-label="Sale price">
    </td>
    <td class="text-right numeric excel-cell-total">
        <span class="excel-total-box js-line-total">{{ number_format($rowTotal, 2) }}</span>
    </td>
    <td class="text-center">
        <button type="button" class="btn btn-sm btn-danger excel-remove-btn js-remove-item" aria-label="Remove product row">&times;</button>
    </td>
</tr>
