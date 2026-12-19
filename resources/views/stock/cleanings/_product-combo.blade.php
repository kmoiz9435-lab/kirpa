@props([
    'name',
    'id',
    'products',
    'selectedId' => null,
    'placeholder' => 'Search product by name or SKU...',
    'required' => false,
    'allowEmpty' => false,
    'emptyLabel' => 'None',
])

@php
    $selectedIdInt = $selectedId ? (int) $selectedId : null;
    $selectedProduct = $selectedIdInt ? $products->firstWhere('id', $selectedIdInt) : null;
    $displayValue = $selectedProduct ? ($selectedProduct->product_name.' ('.$selectedProduct->sku.')') : '';
@endphp

<div class="product-combo" data-product-combo>
    <input type="hidden" name="{{ $name }}" id="{{ $id }}" class="js-combo-value" value="{{ $selectedIdInt ?? '' }}" @if ($required) required @endif>
    <div class="product-combo-input-wrap">
        <input type="search"
               class="form-control product-combo-input js-combo-search @error($name) is-invalid @enderror"
               value="{{ $displayValue }}"
               placeholder="{{ $placeholder }}"
               autocomplete="off"
               aria-label="{{ $placeholder }}">
        <button type="button" class="product-combo-search-btn js-combo-toggle" title="Search products" aria-label="Search products">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="11" cy="11" r="8" />
                <line x1="21" y1="21" x2="16.65" y2="16.65" />
            </svg>
        </button>
    </div>
    <div class="product-combo-list js-combo-list" hidden role="listbox">
        @if ($allowEmpty)
            <button type="button"
                    class="product-combo-option js-combo-option {{ $selectedIdInt === null ? 'is-selected' : '' }}"
                    data-id=""
                    data-label=""
                    data-search="{{ strtolower($emptyLabel) }}"
                    data-quantity="0"
                    data-unit="">
                <span>{{ $emptyLabel }}</span>
                <span class="product-combo-avail">Optional</span>
            </button>
        @endif
        @foreach ($products as $option)
            @php
                $avail = (float) ($option->stock?->quantity ?? 0);
                $unit = $option->unit?->short_name ?? '';
                $label = $option->product_name.' ('.$option->sku.')';
            @endphp
            <button type="button"
                    class="product-combo-option js-combo-option {{ $selectedIdInt === $option->id ? 'is-selected' : '' }}"
                    data-id="{{ $option->id }}"
                    data-label="{{ $label }}"
                    data-search="{{ strtolower($label) }}"
                    data-quantity="{{ number_format($avail, 3, '.', '') }}"
                    data-unit="{{ $unit }}">
                <span>{{ $label }}</span>
                <span class="product-combo-avail">{{ number_format($avail, 3) }} {{ $unit }}</span>
            </button>
        @endforeach
        <div class="product-combo-empty js-combo-empty" hidden>No matching products found.</div>
    </div>
</div>
