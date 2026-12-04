@php
    $isEdit = $purchase->exists;
    $value = fn (string $field, mixed $default = null) => old($field, $default ?? $purchase->{$field});
    $discountType = (string) $value('discount_type', 'fixed');
@endphp

<form method="POST" action="{{ $isEdit ? route('purchases.update', $purchase) : route('purchases.store') }}"
      class="purchase-form js-purchase-form">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    @include('purchases.partials.flash')

    <div class="purchase-form-grid">
        <div class="purchase-form-main">
            <section class="card" aria-label="Purchase header">
                <div class="card-header">
                    <div class="card-header-text">
                        <h2 class="card-title">Invoice Details</h2>
                        <p class="card-subtitle">Supplier, invoice number and purchase date.</p>
                    </div>
                </div>
                <div class="card-body">
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="party_id" class="form-label">Supplier <span class="required" aria-hidden="true">*</span></label>
                            <select id="party_id" name="party_id" class="form-control @error('party_id') is-invalid @enderror" required>
                                <option value="" disabled>Select supplier</option>
                                @foreach ($parties as $party)
                                    <option value="{{ $party->id }}" @selected((int) $value('party_id') === $party->id)>{{ $party->party_name }} ({{ $party->party_code }})</option>
                                @endforeach
                            </select>
                            @error('party_id') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Active suppliers and both-type parties only.</p> @enderror
                        </div>

                        <div class="form-field">
                            <label for="invoice_number" class="form-label">Invoice number</label>
                            <div class="form-control form-control-static"><code class="record-code">{{ $purchase->invoice_number }}</code></div>
                            <p class="form-help">Generated automatically and locked.</p>
                        </div>

                        <div class="form-field">
                            <label for="purchase_date" class="form-label">Purchase date <span class="required" aria-hidden="true">*</span></label>
                            <input type="date" id="purchase_date" name="purchase_date"
                                   class="form-control @error('purchase_date') is-invalid @enderror"
                                   value="{{ $value('purchase_date', now()->toDateString()) }}" required>
                            @error('purchase_date') <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="form-field form-field--wide">
                        <label for="notes" class="form-label">Notes</label>
                        <textarea id="notes" name="notes" rows="2" maxlength="1000"
                                  class="form-control @error('notes') is-invalid @enderror"
                                  placeholder="Optional invoice notes">{{ $value('notes') }}</textarea>
                        @error('notes') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            <section class="card" aria-label="Purchase items">
                <div class="card-header">
                    <div class="card-header-text">
                        <h2 class="card-title">Products</h2>
                        <p class="card-subtitle">Search by name, SKU or barcode, then add each product.</p>
                    </div>
                </div>

                <div class="product-picker">
                    <div class="filter-field filter-field--search">
                        <label for="productSearch" class="sr-only">Search products</label>
                        <input type="search" id="productSearch" class="filter-input filter-input--search"
                               placeholder="Search product name, SKU or barcode" autocomplete="off">
                    </div>
                    <select id="productResults" class="form-control product-results" size="4" aria-label="Matching products"></select>
                    <button type="button" class="btn btn-outline btn-sm" id="addProductBtn">Add selected product</button>
                </div>

                <select id="productCatalog" hidden aria-hidden="true">
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}"
                                data-price="{{ $product->purchase_price }}"
                                data-unit="{{ $product->unit?->short_name ?? '' }}"
                                data-label="{{ $product->product_name }} ({{ $product->sku }})@if ($product->barcode) — {{ $product->barcode }}@endif">
                            {{ $product->product_name }} ({{ $product->sku }})
                        </option>
                    @endforeach
                </select>

                <div class="table-responsive">
                    <table class="data-table item-table">
                        <thead>
                            <tr>
                                <th scope="col">Product</th>
                                <th scope="col">Unit</th>
                                <th scope="col">Quantity</th>
                                <th scope="col">Purchase Price</th>
                                <th scope="col">Item Discount</th>
                                <th scope="col" class="text-right">Line Total</th>
                                <th scope="col" class="col-remove">&nbsp;</th>
                            </tr>
                        </thead>
                        <tbody id="itemRows">
                            @forelse ($items as $index => $item)
                                @include('purchases.partials._item-row', ['index' => $index, 'item' => $item])
                            @empty
                                @include('purchases.partials._item-row', ['index' => 0, 'item' => null])
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @error('items') <p class="form-error item-error">{{ $message }}</p> @enderror

                <template id="itemRowTemplate">
                    @include('purchases.partials._item-row', ['index' => '__INDEX__', 'item' => null])
                </template>
            </section>
        </div>

        <aside class="purchase-form-side">
            <section class="card" aria-label="Purchase totals">
                <div class="card-header">
                    <div class="card-header-text">
                        <h2 class="card-title">Totals &amp; Payment</h2>
                        <p class="card-subtitle">Recalculated from the product rows.</p>
                    </div>
                </div>
                <div class="card-body">
                    <dl class="total-list">
                        <div><dt>Subtotal</dt><dd id="summarySubtotal">0.00</dd></div>
                    </dl>

                    <div class="form-field">
                        <label for="discount_type" class="form-label">Discount type</label>
                        <select id="discount_type" name="discount_type" class="form-control js-discount-type">
                            <option value="fixed" @selected($discountType === 'fixed')>Fixed amount</option>
                            <option value="percent" @selected($discountType === 'percent')>Percentage</option>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="discount_value" class="form-label">Discount value</label>
                        <input type="number" id="discount_value" name="discount_value"
                               class="form-control js-discount-value @error('discount_value') is-invalid @enderror"
                               value="{{ $value('discount_value', 0) }}" step="0.01" min="0" inputmode="decimal">
                        @error('discount_value') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <dl class="total-list total-list--result">
                        <div><dt>Discount</dt><dd id="summaryDiscount">0.00</dd></div>
                        <div class="total-grand"><dt>Grand total</dt><dd id="summaryGrandTotal">0.00</dd></div>
                    </dl>

                    <div class="form-field">
                        <label for="paid_amount" class="form-label">Paid amount</label>
                        <input type="number" id="paid_amount" name="paid_amount"
                               class="form-control js-paid @error('paid_amount') is-invalid @enderror"
                               value="{{ $value('paid_amount', 0) }}" step="0.01" min="0" inputmode="decimal">
                        @error('paid_amount') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Leave as 0 for a credit purchase.</p> @enderror
                    </div>

                    <dl class="total-list total-list--result">
                        <div><dt>Due amount</dt><dd id="summaryDue">0.00</dd></div>
                        <div><dt>Payment status</dt><dd><span id="summaryPaymentStatus" class="pay-badge pay-badge--unpaid">Unpaid</span></dd></div>
                    </dl>
                </div>
            </section>
        </aside>
    </div>

    <div class="form-footer">
        <a href="{{ route('purchases.index') }}" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-primary js-submit-btn">
            <span class="submit-label">{{ $isEdit ? 'Save changes' : 'Record purchase' }}</span>
        </button>
    </div>
</form>
