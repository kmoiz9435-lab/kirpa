@php
    $isEdit = $product->exists;
    $value = fn (string $field, mixed $default = null) => old($field, $default ?? $product->{$field});
@endphp

<form
    method="POST"
    action="{{ $isEdit ? route('products.update', $product) : route('products.store') }}"
    enctype="multipart/form-data"
    class="product-form js-product-form"
>
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    @include('products.partials.flash')

    <div class="product-form-layout">
        <div class="product-form-main">
            <section class="form-section">
                <div class="form-section-heading">
                    <h2 class="form-section-title">Product information</h2>
                    <p class="form-section-subtitle">Core catalogue details used across the business.</p>
                </div>

                <div class="form-grid">
                    <div class="form-field form-field--wide">
                        <label for="product_name" class="form-label">Product name <span class="required" aria-hidden="true">*</span></label>
                        <input
                            type="text"
                            id="product_name"
                            name="product_name"
                            class="form-control @error('product_name') is-invalid @enderror"
                            value="{{ $value('product_name') }}"
                            maxlength="150"
                            autocomplete="off"
                            required
                            autofocus
                        >
                        @error('product_name') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="sku" class="form-label">SKU <span class="required" aria-hidden="true">*</span></label>
                        <input
                            type="text"
                            id="sku"
                            name="sku"
                            class="form-control @error('sku') is-invalid @enderror"
                            value="{{ $value('sku') }}"
                            maxlength="64"
                            autocomplete="off"
                            placeholder="e.g. LAP-001"
                            required
                        >
                        @error('sku') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Unique identifier. Saved in uppercase.</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="barcode" class="form-label">Barcode</label>
                        <input
                            type="text"
                            id="barcode"
                            name="barcode"
                            class="form-control @error('barcode') is-invalid @enderror"
                            value="{{ $value('barcode') }}"
                            maxlength="64"
                            autocomplete="off"
                            placeholder="Optional"
                        >
                        @error('barcode') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Leave blank when not applicable.</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="category_id" class="form-label">Category <span class="required" aria-hidden="true">*</span></label>
                        <select
                            id="category_id"
                            name="category_id"
                            class="form-control @error('category_id') is-invalid @enderror"
                            required
                        >
                            <option value="" disabled>Select a category</option>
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
                            <option value="" disabled>Select a unit</option>
                            @foreach ($units as $unit)
                                <option value="{{ $unit->id }}" @selected((int) $value('unit_id') === $unit->id)>{{ $unit->unit_name }} ({{ $unit->short_name }})@if ($unit->status !== 'active') — inactive @endif</option>
                            @endforeach
                        </select>
                        @error('unit_id') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            <section class="form-section">
                <div class="form-section-heading">
                    <h2 class="form-section-title">Pricing &amp; stock</h2>
                    <p class="form-section-subtitle">Amounts are stored with two decimals; quantities with three.</p>
                </div>

                <div class="form-grid">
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
                            inputmode="decimal"
                            required
                        >
                        @error('sale_price') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="minimum_stock" class="form-label">Minimum stock alert</label>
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
                        @error('minimum_stock') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Low-stock warning threshold.</p> @enderror
                    </div>

                    <div class="form-field">
                        @if ($isEdit)
                            <span class="form-label">Opening stock</span>
                            <div class="form-control form-control-static">
                                {{ number_format((float) $product->opening_stock, 3) }} {{ $product->unit?->unit_name }}
                            </div>
                            <p class="form-help">Locked after creation to preserve stock history.</p>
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
                            @error('opening_stock') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Initial quantity; recorded once as an opening movement.</p> @enderror
                        @endif
                    </div>

                    <div class="form-field form-field--wide">
                        <label for="description" class="form-label">Description</label>
                        <textarea
                            id="description"
                            name="description"
                            class="form-control @error('description') is-invalid @enderror"
                            rows="4"
                            maxlength="1000"
                            placeholder="Optional notes about this product"
                        >{{ $value('description') }}</textarea>
                        @error('description') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>
        </div>

        <aside class="product-form-side">
            <section class="form-section">
                <div class="form-section-heading">
                    <h2 class="form-section-title">Product image</h2>
                    <p class="form-section-subtitle">JPG, PNG or WEBP up to 2 MB.</p>
                </div>

                <div class="image-upload">
                    <img
                        id="imagePreview"
                        class="image-preview"
                        src="{{ $product->image_url ?: asset('assets/images/product-placeholder.svg') }}"
                        data-placeholder="{{ asset('assets/images/product-placeholder.svg') }}"
                        alt="Product image preview"
                    >
                    <label for="product_image" class="btn btn-outline btn-sm image-upload-btn">Choose image</label>
                    <input
                        type="file"
                        id="product_image"
                        name="product_image"
                        class="sr-only"
                        accept="image/jpeg,image/png,image/webp"
                    >
                    <p class="form-help" id="imageFileName">No file selected</p>
                    @error('product_image') <p class="form-error">{{ $message }}</p> @enderror

                    @if ($isEdit && $product->product_image)
                        <label class="checkbox-field">
                            <input type="checkbox" name="remove_image" value="1" class="js-remove-image">
                            <span>Remove current image</span>
                        </label>
                    @endif
                </div>
            </section>

            <section class="form-section">
                <div class="form-section-heading">
                    <h2 class="form-section-title">Status</h2>
                </div>
                <div class="form-field">
                    <label for="status" class="form-label">Product status</label>
                    <select id="status" name="status" class="form-control @error('status') is-invalid @enderror">
                        <option value="active" @selected($value('status') === 'active')>Active</option>
                        <option value="inactive" @selected($value('status') === 'inactive')>Inactive</option>
                    </select>
                    @error('status') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Inactive products stay in the catalogue but are not offered for sale.</p> @enderror
                </div>
            </section>

            @if ($isEdit)
                <section class="form-section stock-summary">
                    <div class="form-section-heading">
                        <h2 class="form-section-title">Current stock</h2>
                        <p class="form-section-subtitle">Read-only inventory position.</p>
                    </div>
                    <dl class="stock-summary-list">
                        <div>
                            <dt>On hand</dt>
                            <dd>{{ number_format((float) ($product->stock?->quantity ?? 0), 3) }}</dd>
                        </div>
                        <div>
                            <dt>Opening</dt>
                            <dd>{{ number_format((float) $product->opening_stock, 3) }}</dd>
                        </div>
                        <div>
                            <dt>Minimum</dt>
                            <dd>{{ number_format((float) $product->minimum_stock, 3) }}</dd>
                        </div>
                    </dl>
                </section>
            @endif
        </aside>
    </div>

    <div class="form-footer">
        <a href="{{ route('products.index') }}" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-primary js-submit-btn">
            <span class="submit-label">{{ $isEdit ? 'Save changes' : 'Create product' }}</span>
        </button>
    </div>
</form>
