@php
    $idValue = $line[$idField] ?? '__ID__';
    $name = $line['product_name'] ?? '';
    $sku = $line['sku'] ?? '';
    $unit = $line['unit'] ?? '';
    $available = (float) ($line['available'] ?? 0);
    $price = (float) ($line['unit_price'] ?? 0);
    $quantity = old('items.'.$index.'.quantity', (float) ($line['quantity'] ?? 0));
    $condition = old('items.'.$index.'.condition', $line['condition'] ?? 'good');
    $note = old('items.'.$index.'.note', $line['note'] ?? '');
@endphp
<tr class="return-line js-return-line" data-id="{{ $idValue }}"
    data-name="{{ $name }}" data-sku="{{ $sku }}" data-unit="{{ $unit }}"
    data-available="{{ $available }}" data-price="{{ $price }}">
    <td>
        <input type="hidden" name="items[{{ $index }}][{{ $idField }}]" value="{{ $idValue }}">
        <input type="hidden" name="items[{{ $index }}][note]" value="{{ $note }}">
        <span class="record-name">{{ $name }}</span>
        <span class="record-subtitle">{{ $sku }}</span>
    </td>
    <td>{{ $unit ?: '—' }}</td>
    <td class="text-right numeric js-line-available">{{ number_format($available, 3) }}</td>
    <td class="text-right numeric">{{ number_format($price, 2) }}</td>
    <td>
        <input type="number" name="items[{{ $index }}][quantity]" value="{{ $quantity }}"
               class="form-control js-line-qty" min="0" max="{{ $available }}" step="0.001"
               data-price="{{ $price }}" inputmode="decimal" aria-label="Return quantity for {{ $name }}">
    </td>
    <td>
        <select name="items[{{ $index }}][condition]" class="form-control js-line-condition" aria-label="Condition for {{ $name }}">
            <option value="good" @selected($condition === 'good')>Good</option>
            <option value="damaged" @selected($condition === 'damaged')>Damaged</option>
        </select>
    </td>
    <td class="text-right numeric js-line-amount">{{ number_format($quantity * $price, 2) }}</td>
    <td><button type="button" class="btn btn-sm btn-danger js-remove-line" aria-label="Remove {{ $name }}">&times;</button></td>
</tr>
