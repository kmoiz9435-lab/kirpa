<tr class="js-item-row" data-index="{{ $index }}">
    <td>
        <select class="form-control js-product-select" name="items[{{ $index }}][product_id]" required>
            <option value="" disabled @selected(! $item || ! $item->product_id)>Select product</option>
            @foreach ($products as $product)
                <option
                    value="{{ $product->id }}"
                    data-price="{{ $product->purchase_price }}"
                    data-unit="{{ $product->unit?->short_name ?? '' }}"
                    @selected($item && (int) $item->product_id === $product->id)
                >{{ $product->product_name }} ({{ $product->sku }})@if ($product->barcode) — {{ $product->barcode }}@endif</option>
            @endforeach
        </select>
    </td>
    <td class="text-center"><span class="item-unit js-item-unit">{{ $item?->product?->unit?->short_name ?? '' }}</span></td>
    <td>
        <input type="number" name="items[{{ $index }}][quantity]" class="form-control js-qty"
               value="{{ $item ? $item->quantity : 1 }}" step="0.001" min="0.001" required inputmode="decimal">
    </td>
    <td>
        <input type="number" name="items[{{ $index }}][purchase_price]" class="form-control js-price"
               value="{{ $item ? $item->purchase_price : 0 }}" step="0.01" min="0" required inputmode="decimal">
    </td>
    <td>
        <input type="number" name="items[{{ $index }}][discount]" class="form-control js-discount"
               value="{{ $item ? $item->discount : 0 }}" step="0.01" min="0" inputmode="decimal">
    </td>
    <td class="text-right numeric js-line-total">{{ number_format($item ? (float) $item->total : 0, 2) }}</td>
    <td class="text-center">
        <button type="button" class="btn btn-sm btn-danger js-remove-item" aria-label="Remove product row">&times;</button>
    </td>
</tr>
