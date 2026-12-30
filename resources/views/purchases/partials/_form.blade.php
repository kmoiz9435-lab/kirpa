@php
    $isEdit = $purchase->exists;
    $value = fn (string $field, mixed $default = null) => old($field, $default ?? $purchase->{$field});
    $discountType = (string) $value('discount_type', 'fixed');
    $brokerCommType = (string) $value('broker_commission_type', 'percent');

    $productCatalogData = $products->map(function ($product) {
        $baseName = $product->unit?->unit_name ?? 'Unit';
        $baseShort = $product->unit?->short_name ?? $baseName;

        $units = [];
        if ($product->unit_id) {
            $units[] = [
                'id' => (int) $product->unit_id,
                'name' => $baseName,
                'short' => $baseShort,
                'factor' => 1.0,
                'is_base' => true,
            ];
        }

        foreach (($product->productUnits ?? []) as $extra) {
            if ($extra->is_base || (int) $extra->unit_id === (int) $product->unit_id) {
                continue;
            }
            $uName = $extra->unit_name ?: ($extra->unit?->unit_name ?? 'Unit');
            $uShort = $extra->unit_short_name ?: ($extra->unit?->short_name ?? $uName);
            $factor = (float) $extra->conversion_factor;
            $units[] = [
                'id' => (int) $extra->unit_id,
                'name' => $uName,
                'short' => $factor > 0 && $factor !== 1.0 ? ($uShort . ' (' . rtrim(rtrim(number_format($factor, 3, '.', ''), '0'), '.') . ' ' . $baseShort . ')') : $uShort,
                'factor' => $factor,
                'is_base' => false,
            ];
        }

        return [
            'id' => (int) $product->id,
            'name' => $product->product_name,
            'sku' => $product->sku ?? '',
            'barcode' => $product->barcode ?? '',
            'price' => (float) $product->purchase_price,
            'stock' => (float) ($product->stock?->quantity ?? 0),
            'warehouse_stocks' => $product->warehouseStocks
                ->mapWithKeys(fn ($ws) => [(string) $ws->warehouse_id => (float) $ws->quantity])
                ->all(),
            'unit_id' => $product->unit_id ? (int) $product->unit_id : null,
            'unit_name' => $baseName,
            'unit_short' => $baseShort,
            'label' => $product->product_name . ' (' . $product->sku . ')' . ($product->barcode ? ' — ' . $product->barcode : ''),
            'units' => $units,
        ];
    })->values();

    $productsById = $productCatalogData->keyBy('id')->all();

    $oldItems = old('items');
    $rows = is_array($oldItems) && count($oldItems) > 0
        ? collect(array_values($oldItems))->map(fn ($row) => (object) $row)
        : $items;

    $partyCatalogData = $parties->map(fn ($party) => [
        'id' => (int) $party->id,
        'name' => $party->party_name,
        'code' => $party->party_code ?? '',
        'mobile' => $party->mobile ?? '',
        'label' => $party->party_name . ' (' . $party->party_code . ')',
    ])->values();
    $selectedPartyId = $value('party_id') ? (int) $value('party_id') : '';
    $selectedParty = $selectedPartyId ? $partyCatalogData->firstWhere('id', $selectedPartyId) : null;
    $selectedPartyLabel = $selectedParty['label'] ?? '';

    $brokerCatalogData = collect($brokers ?? [])->map(fn ($broker) => [
        'id' => (int) $broker->id,
        'name' => $broker->broker_name,
        'code' => $broker->broker_code ?? '',
        'mobile' => $broker->mobile ?? '',
        'commission_type' => $broker->commission_type ?? 'percent',
        'default_commission_rate' => (float) ($broker->default_commission_rate ?? 0),
        'label' => $broker->broker_name . ' (' . $broker->broker_code . ')',
    ])->values();
    $selectedBrokerId = $value('broker_id') ? (int) $value('broker_id') : '';
    $selectedBroker = $selectedBrokerId ? $brokerCatalogData->firstWhere('id', $selectedBrokerId) : null;
    $selectedBrokerLabel = $selectedBroker['label'] ?? '';
@endphp

<form method="POST" action="{{ $isEdit ? route('purchases.update', $purchase) : route('purchases.store') }}"
      class="purchase-form purchase-form--compact js-purchase-form">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    @include('purchases.partials.flash')

    <script type="application/json" id="partyCatalogData">@json($partyCatalogData)</script>
    <script type="application/json" id="brokerCatalogData">@json($brokerCatalogData)</script>
    <script type="application/json" id="productCatalogData">@json($productCatalogData)</script>

    @if (! empty($sourceOrder))
        <input type="hidden" name="purchase_order_id" value="{{ $sourceOrder->id }}">
        <section class="card" style="margin-bottom: 14px; border-color: #93c5fd; background: #eff6ff;">
            <div class="card-body card-body--compact" style="display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap;">
                <div>
                    <strong style="color: #1e40af;">Receiving Purchase Order {{ $sourceOrder->order_number }}</strong>
                    <div style="font-size: 0.82rem; color: #334155;">
                        Choose <strong>Fully Received</strong> (all remaining qty) or <strong>Partially Received</strong> (reduce item qty below; remaining qty stays pending on the order).
                    </div>
                </div>
                <div style="display: flex; align-items: center; gap: 12px;">
                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.84rem; font-weight: 600; cursor: pointer;">
                        <input type="radio" name="po_receive_mode" value="full" checked class="js-po-mode">
                        <span>Fully Received</span>
                    </label>
                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.84rem; font-weight: 600; cursor: pointer;">
                        <input type="radio" name="po_receive_mode" value="partial" class="js-po-mode">
                        <span>Partially Received</span>
                    </label>
                </div>
            </div>
        </section>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const qtyInputs = Array.from(document.querySelectorAll('#itemRows .js-qty'));
                const fullValues = qtyInputs.map(el => el.value);
                document.querySelectorAll('.js-po-mode').forEach(radio => {
                    radio.addEventListener('change', function () {
                        if (this.value === 'full') {
                            qtyInputs.forEach((el, i) => {
                                el.value = fullValues[i];
                                el.dispatchEvent(new Event('input', { bubbles: true }));
                            });
                        } else if (qtyInputs[0]) {
                            qtyInputs[0].focus();
                            qtyInputs[0].select();
                        }
                    });
                });
            });
        </script>
    @endif

    <div class="purchase-form-stack">
        <section class="card" aria-label="Purchase header">
            <div class="card-body card-body--compact">
                <div class="purchase-header-row-top">
                    <div class="form-field">
                        <label for="partySearch" class="form-label">Supplier <span class="required" aria-hidden="true">*</span></label>
                        <div class="search-combo">
                            <input type="search" id="partySearch"
                                   class="form-control search-combo-input js-party-search @error('party_id') is-invalid @enderror"
                                   value="{{ $selectedPartyLabel }}"
                                   placeholder="Search supplier name, code or mobile..."
                                   autocomplete="off" required>
                            <input type="hidden" id="party_id" name="party_id" value="{{ $selectedPartyId }}">
                            <span class="search-combo-caret" aria-hidden="true">&#9662;</span>
                        </div>
                        @error('party_id') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="purchase_date" class="form-label">Purchase date <span class="required" aria-hidden="true">*</span></label>
                        <input type="date" id="purchase_date" name="purchase_date"
                               class="form-control @error('purchase_date') is-invalid @enderror"
                               value="{{ $value('purchase_date', now()->toDateString()) }}" required>
                        @error('purchase_date') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="truck_no" class="form-label">Truck / Gari No</label>
                        <input type="text" id="truck_no" name="truck_no" maxlength="60"
                               class="form-control @error('truck_no') is-invalid @enderror"
                               value="{{ $value('truck_no') }}"
                               placeholder="e.g. TLA-123">
                        @error('truck_no') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="notes" class="form-label">Notes / Hawala</label>
                        <input type="text" id="notes" name="notes" maxlength="1000"
                               class="form-control @error('notes') is-invalid @enderror"
                               value="{{ $value('notes') }}"
                               placeholder="Optional hawala / deal notes">
                        @error('notes') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="invoice-row-6 invoice-broker-row">
                    <div class="form-field">
                        <label for="brokerSearch" class="form-label">Broker (Optional)</label>
                        <div class="search-combo">
                            <input type="search" id="brokerSearch"
                                   class="form-control search-combo-input js-broker-search @error('broker_id') is-invalid @enderror"
                                   value="{{ $selectedBrokerLabel }}"
                                   placeholder="Search broker or leave blank..."
                                   autocomplete="off">
                            <input type="hidden" id="broker_id" name="broker_id" value="{{ $selectedBrokerId }}">
                            <span class="search-combo-caret" aria-hidden="true">&#9662;</span>
                        </div>
                        @error('broker_id') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="broker_commission_type" class="form-label">Commission type</label>
                        <select id="broker_commission_type" name="broker_commission_type" class="form-control js-broker-type @error('broker_commission_type') is-invalid @enderror">
                            <option value="percent" @selected($brokerCommType === 'percent')>Percentage (%)</option>
                            <option value="fixed" @selected($brokerCommType === 'fixed')>Fixed amount</option>
                            <option value="per_unit" @selected($brokerCommType === 'per_unit')>Per unit</option>
                        </select>
                        @error('broker_commission_type') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="broker_commission_rate" class="form-label">Commission rate</label>
                        <input type="number" id="broker_commission_rate" name="broker_commission_rate"
                               class="form-control js-broker-rate @error('broker_commission_rate') is-invalid @enderror"
                               value="{{ $value('broker_commission_rate', 0) }}" step="0.01" min="0" inputmode="decimal">
                        @error('broker_commission_rate') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="credit_days" class="form-label">Credit days</label>
                        <input type="number" id="credit_days" name="credit_days"
                               class="form-control js-credit-days @error('credit_days') is-invalid @enderror"
                               value="{{ $value('credit_days') }}" min="0" max="3650" step="1"
                               placeholder="e.g. 15" inputmode="numeric">
                        @error('credit_days') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="due_date" class="form-label">Payment due date</label>
                        <input type="date" id="due_date" name="due_date"
                               class="form-control js-due-date @error('due_date') is-invalid @enderror"
                               value="{{ old('due_date', $purchase->due_date?->format('Y-m-d')) }}">
                        @error('due_date') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="warehouse_id" class="form-label">Warehouse</label>
                        <select id="warehouse_id" name="warehouse_id" class="form-control @error('warehouse_id') is-invalid @enderror">
                            @foreach ($warehouses ?? collect() as $wh)
                                <option value="{{ $wh->id }}" @selected((int) old('warehouse_id', $purchase->warehouse_id ?? ($defaultWarehouseId ?? null)) === $wh->id)>
                                    {{ $wh->name }} ({{ $wh->code }})
                                </option>
                            @endforeach
                        </select>
                        @error('warehouse_id') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <span class="form-label">Ledger flag</span>
                        <label class="invoice-check-box" for="is_pending_soda">
                            <input type="hidden" name="is_pending_soda" value="0">
                            <input type="checkbox" id="is_pending_soda" name="is_pending_soda" value="1"
                                   @checked((bool) old('is_pending_soda', $purchase->is_pending_soda))>
                            <span>Pending Soda</span>
                        </label>
                        @error('is_pending_soda') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>
        </section>

        <section class="card purchase-sheet-card" aria-label="Purchase items">
            <div class="table-responsive excel-table-wrap">
                <table class="data-table item-table excel-item-table">
                    <thead>
                        <datalist id="purchase-lots-datalist"></datalist>
                        <script>
                            window.__purchaseLotsByProduct = @json(
                                \App\Models\ProductLot::query()
                                    ->orderBy('lot_number')
                                    ->get(['product_id', 'lot_number'])
                                    ->groupBy('product_id')
                                    ->map(fn ($g) => $g->pluck('lot_number')->values())
                            );
                            document.addEventListener('focusin', function (e) {
                                if (!e.target.classList || !e.target.classList.contains('js-lot-input')) return;
                                var row = e.target.closest('tr');
                                var pid = row ? (row.querySelector('.js-product-id')?.value || '') : '';
                                var dl = document.getElementById('purchase-lots-datalist');
                                if (!dl) return;
                                dl.innerHTML = '';
                                var lots = (window.__purchaseLotsByProduct && window.__purchaseLotsByProduct[pid]) || [];
                                lots.forEach(function (lotNo) {
                                    var opt = document.createElement('option');
                                    opt.value = lotNo;
                                    dl.appendChild(opt);
                                });
                            });
                        </script>
                        <tr>
                            <th scope="col" class="col-rownum text-center">#</th>
                            <th scope="col" class="col-product">Product</th>
                            <th scope="col" class="col-unit">Lot #</th>
                            <th scope="col" class="col-unit">Unit</th>
                            <th scope="col" class="col-qty">Quantity</th>
                            <th scope="col" class="col-qty">Gross Wt</th>
                            <th scope="col" class="col-qty">Tare</th>
                            <th scope="col" class="col-qty">Claim</th>
                            <th scope="col" class="col-qty">Net Wt</th>
                            <th scope="col" class="col-unit">Rate Type</th>
                            <th scope="col" class="col-price">Purchase Price</th>
                            <th scope="col" class="col-qty">Claim Rate</th>
                            <th scope="col" class="col-discount">Item Discount</th>
                            <th scope="col" class="col-total text-right">Line Total</th>
                            <th scope="col" class="col-remove">&nbsp;</th>
                        </tr>
                    </thead>
                    <tbody id="itemRows">
                        @forelse ($rows as $index => $item)
                            @include('purchases.partials._item-row', ['index' => $index, 'item' => $item, 'productsById' => $productsById])
                        @empty
                            @include('purchases.partials._item-row', ['index' => 0, 'item' => null, 'productsById' => $productsById])
                        @endforelse
                    </tbody>
                </table>
            </div>
            @error('items') <p class="form-error item-error">{{ $message }}</p> @enderror

            <div class="excel-sheet-bar">
                <button type="button" class="btn btn-outline btn-sm" id="addRowBtn">+ Add row</button>
                <span class="excel-sheet-hint">Search name, SKU or barcode inside Product &middot; Press Enter to move or add next row</span>
            </div>

            <template id="itemRowTemplate">
                @include('purchases.partials._item-row', ['index' => '__INDEX__', 'item' => null, 'productsById' => $productsById])
            </template>
        </section>

        <section class="card purchase-totals-footer" aria-label="Purchase totals">
            <div class="card-body card-body--compact">
                <div class="purchase-footer-layout">
                    <div class="purchase-footer-inputs">
                        <div class="form-field">
                            <label for="discount_type" class="form-label">Discount type</label>
                            <select id="discount_type" name="discount_type" class="form-control js-discount-type">
                                <option value="fixed" @selected($discountType === 'fixed')>Fixed amount</option>
                                <option value="percent" @selected($discountType === 'percent')>Percentage (%)</option>
                            </select>
                        </div>

                        <div class="form-field">
                            <label for="discount_value" class="form-label">Discount value</label>
                            <input type="number" id="discount_value" name="discount_value"
                                   class="form-control js-discount-value @error('discount_value') is-invalid @enderror"
                                   value="{{ $value('discount_value', 0) }}" step="0.01" min="0" inputmode="decimal">
                            @error('discount_value') <p class="form-error">{{ $message }}</p> @enderror
                        </div>

                        <div class="form-field">
                            <label for="freight_charges" class="form-label">Freight charges</label>
                            <input type="number" id="freight_charges" name="freight_charges"
                                   class="form-control js-freight-charges @error('freight_charges') is-invalid @enderror"
                                   value="{{ $value('freight_charges', 0) }}" step="0.01" min="0" inputmode="decimal">
                            @error('freight_charges') <p class="form-error">{{ $message }}</p> @enderror
                        </div>

                        <div class="form-field">
                            <label for="other_charges" class="form-label">Other charges</label>
                            <input type="number" id="other_charges" name="other_charges"
                                   class="form-control js-other-charges @error('other_charges') is-invalid @enderror"
                                   value="{{ $value('other_charges', 0) }}" step="0.01" min="0" inputmode="decimal">
                            @error('other_charges') <p class="form-error">{{ $message }}</p> @enderror
                        </div>

                        <div class="form-field">
                            <label for="paid_amount" class="form-label">Paid amount (0 = credit)</label>
                            <input type="number" id="paid_amount" name="paid_amount"
                                   class="form-control js-paid @error('paid_amount') is-invalid @enderror"
                                   value="{{ $value('paid_amount', 0) }}" step="0.01" min="0" inputmode="decimal">
                            @error('paid_amount') <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="purchase-footer-summary">
                        <div class="summary-chip">
                            <span>Subtotal</span>
                            <strong id="summarySubtotal">0.00</strong>
                        </div>
                        <div class="summary-chip">
                            <span>Discount</span>
                            <strong id="summaryDiscount">0.00</strong>
                        </div>
                        <div class="summary-chip">
                            <span>Charges</span>
                            <strong id="summaryCharges">{{ number_format((float) $value('freight_charges', 0) + (float) $value('other_charges', 0), 2) }}</strong>
                        </div>
                        <div class="summary-chip summary-chip--primary">
                            <span>Grand total</span>
                            <strong id="summaryGrandTotal">0.00</strong>
                        </div>
                        <div class="summary-chip">
                            <span>Due amount</span>
                            <strong id="summaryDue">0.00</strong>
                        </div>
                        <div class="summary-chip">
                            <span>Broker comm.</span>
                            <strong id="summaryBrokerCommission">{{ number_format((float) ($purchase->broker_commission_amount ?? 0), 2) }}</strong>
                        </div>
                        <div class="summary-chip summary-chip--status">
                            <span>Status</span>
                            <span id="summaryPaymentStatus" class="pay-badge pay-badge--unpaid">Unpaid</span>
                        </div>
                    </div>

                    <div class="purchase-footer-actions">
                        <a href="{{ route('purchases.index') }}" class="btn btn-outline btn-sm">Cancel</a>
                        <button type="submit" class="btn btn-primary btn-sm js-submit-btn">
                            <span class="submit-label">{{ $isEdit ? 'Save changes' : 'Record purchase' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </section>
    </div>
</form>
