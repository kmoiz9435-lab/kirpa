@php
    $isEdit = $product->exists;
    $value = fn (string $field, mixed $default = null) => old($field, $default ?? $product->{$field});
@endphp

<form
    method="POST"
    action="{{ $isEdit ? route('products.update', $product) : route('products.store') }}"
    class="product-form product-form--compact js-product-form"
>
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    @include('products.partials.flash')

    @if (! $isEdit)
        <input type="hidden" name="status" value="active">
    @endif

    <div class="product-compact-rows">
        <div class="product-grid product-grid--4">
            <div class="form-field">
                <label for="product_name" class="form-label">Product name <span class="required" aria-hidden="true">*</span></label>
                <input
                    type="text"
                    id="product_name"
                    name="product_name"
                    class="form-control @error('product_name') is-invalid @enderror"
                    value="{{ $value('product_name') }}"
                    maxlength="150"
                    autocomplete="off"
                    placeholder="Product name"
                    required
                    autofocus
                >
                @error('product_name') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="category_id" class="form-label">Category <span class="required" aria-hidden="true">*</span></label>
                <select
                    id="category_id"
                    name="category_id"
                    class="form-control @error('category_id') is-invalid @enderror"
                    required
                >
                    <option value="" disabled @selected(! $value('category_id'))>Select category</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((int) $value('category_id') === $category->id)>{{ $category->category_name }} ({{ $category->category_code }})@if ($category->status !== 'active') — inactive @endif</option>
                    @endforeach
                </select>
                @error('category_id') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="unit_id" class="form-label">Unit <span class="required" aria-hidden="true">*</span></label>
                <select
                    id="unit_id"
                    name="unit_id"
                    class="form-control @error('unit_id') is-invalid @enderror"
                    required
                >
                    <option value="" disabled @selected(! $value('unit_id'))>Select unit</option>
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}" @selected((int) $value('unit_id') === $unit->id)>{{ $unit->unit_name }} ({{ $unit->short_name }})@if ($unit->status !== 'active') — inactive @endif</option>
                    @endforeach
                </select>
                @error('unit_id') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="sku" class="form-label">Item code</label>
                <input
                    type="text"
                    id="sku"
                    class="form-control form-control-static"
                    value="{{ $isEdit ? $product->sku : 'Auto on save' }}"
                    readonly
                    tabindex="-1"
                    aria-readonly="true"
                >
            </div>
        </div>

        <div class="product-grid product-grid--4">
            <div class="form-field">
                <label for="purchase_price" class="form-label">Purchase price <span class="required" aria-hidden="true">*</span></label>
                <input
                    type="number"
                    id="purchase_price"
                    name="purchase_price"
                    class="form-control @error('purchase_price') is-invalid @enderror"
                    value="{{ $value('purchase_price') }}"
                    step="0.01"
                    min="0"
                    placeholder="0.00"
                    inputmode="decimal"
                    required
                >
                @error('purchase_price') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="sale_price" class="form-label">Sale price <span class="required" aria-hidden="true">*</span></label>
                <input
                    type="number"
                    id="sale_price"
                    name="sale_price"
                    class="form-control @error('sale_price') is-invalid @enderror"
                    value="{{ $value('sale_price') }}"
                    step="0.01"
                    min="0"
                    placeholder="0.00"
                    inputmode="decimal"
                    required
                >
                @error('sale_price') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                @if ($isEdit)
                    <span class="form-label">Opening stock</span>
                    <div class="form-control form-control-static" title="Locked after creation">
                        {{ number_format((float) $product->opening_stock, 3) }} {{ $product->unit?->short_name ?? $product->unit?->unit_name }}
                    </div>
                @else
                    <label for="opening_stock" class="form-label">Opening stock</label>
                    <input
                        type="number"
                        id="opening_stock"
                        name="opening_stock"
                        class="form-control @error('opening_stock') is-invalid @enderror"
                        value="{{ $value('opening_stock', 0) }}"
                        step="0.001"
                        min="0"
                        inputmode="decimal"
                    >
                    @error('opening_stock') <p class="form-error">{{ $message }}</p> @enderror
                @endif
            </div>

            <div class="form-field">
                <label for="minimum_stock" class="form-label">Min. stock alert</label>
                <input
                    type="number"
                    id="minimum_stock"
                    name="minimum_stock"
                    class="form-control @error('minimum_stock') is-invalid @enderror"
                    value="{{ $value('minimum_stock', 0) }}"
                    step="0.001"
                    min="0"
                    inputmode="decimal"
                >
                @error('minimum_stock') <p class="form-error">{{ $message }}</p> @enderror
            </div>
        </div>

        @if ($isEdit)
            <div class="product-grid product-grid--edit-meta">
                <div class="form-field">
                    <label for="description" class="form-label">Description</label>
                    <input
                        type="text"
                        id="description"
                        name="description"
                        class="form-control @error('description') is-invalid @enderror"
                        value="{{ $value('description') }}"
                        maxlength="1000"
                        placeholder="Optional notes"
                    >
                    @error('description') <p class="form-error">{{ $message }}</p> @enderror
                </div>

                <div class="form-field">
                    <label for="status" class="form-label">Status</label>
                    <select id="status" name="status" class="form-control @error('status') is-invalid @enderror">
                        <option value="active" @selected($value('status') === 'active')>Active</option>
                        <option value="inactive" @selected($value('status') === 'inactive')>Inactive</option>
                    </select>
                    @error('status') <p class="form-error">{{ $message }}</p> @enderror
                </div>

                <div class="form-field">
                    <span class="form-label">On hand</span>
                    <div class="form-control form-control-static">
                        {{ number_format((float) ($product->stock?->quantity ?? 0), 3) }} {{ $product->unit?->short_name ?? '' }}
                    </div>
                </div>
            </div>
        @else
            <div class="form-field">
                <label for="description" class="form-label">Description</label>
                <input
                    type="text"
                    id="description"
                    name="description"
                    class="form-control @error('description') is-invalid @enderror"
                    value="{{ $value('description') }}"
                    maxlength="1000"
                    placeholder="Optional notes about this product"
                >
                @error('description') <p class="form-error">{{ $message }}</p> @enderror
            </div>
        @endif
    </div>

    <div class="form-footer form-footer--compact">
        <a href="{{ route('products.index') }}" class="btn btn-outline btn-sm">Cancel</a>
        <button type="submit" class="btn btn-primary btn-sm js-submit-btn">
            <span class="submit-label">{{ $isEdit ? 'Save changes' : 'Create product' }}</span>
        </button>
    </div>
</form>
