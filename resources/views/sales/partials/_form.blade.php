@php
    $isEdit = $sale->exists;
    $value = fn (string $field, mixed $default = null) => old($field, $default ?? $sale->{$field});
    $discountType = (string) $value('discount_type', 'fixed');
    $brokerCommType = (string) $value('broker_commission_type', 'percent');

    $allActiveUnits = \App\Models\Unit::query()
        ->where('status', 'active')
        ->orderBy('unit_name')
        ->get(['id', 'unit_name', 'short_name']);

    $productCatalogData = $products->map(function ($product) use ($allActiveUnits) {
        $baseName = $product->unit?->unit_name ?? 'Unit';
        $baseShort = $product->unit?->short_name ?? $baseName;
        $baseShortUpper = strtoupper(trim($baseShort));
        $baseNameUpper = strtoupper(trim($baseName));

        $extraUnits = collect($product->productUnits ?? [])->filter(
            fn ($extra) => ! $extra->is_base && (int) $extra->unit_id !== (int) $product->unit_id
        );
        $extraByUnitId = $extraUnits->keyBy('unit_id');

        $isRelatedUnit = function ($u) use ($baseShortUpper, $baseNameUpper) {
            $uShort = strtoupper(trim((string) $u->short_name));
            $uName = strtoupper(trim((string) $u->unit_name));

            if (in_array($baseShortUpper, ['KG', 'TON', 'MT'], true) || in_array($baseNameUpper, ['KILOGRAM', 'TON'], true)) {
                return str_contains($uShort, 'KG')
                    || str_contains($uName, 'KG')
                    || str_contains($uName, 'KILOGRAM')
                    || str_contains($uShort, 'TON')
                    || str_contains($uName, 'TON')
                    || $uShort === 'MT'
                    || str_contains($uShort, 'BAG')
                    || str_contains($uName, 'BAG')
                    || $uShort === 'GM'
                    || str_contains($uName, 'GRAM');
            }

            if ($baseShortUpper === 'LTR' || $baseNameUpper === 'LITER') {
                return str_contains($uShort, 'LTR') || str_contains($uName, 'LITER') || $uShort === 'ML';
            }

            if ($baseShortUpper === 'PCS' || $baseNameUpper === 'PIECES') {
                return in_array($uShort, ['PCS', 'DOZ', 'PKT', 'BOX'], true)
                    || str_contains($uName, 'PIECE');
            }

            return str_contains($uShort, $baseShortUpper) || str_contains($uName, $baseNameUpper);
        };

        $detectFactor = function ($u) use ($baseShortUpper, $baseNameUpper) {
            $text = trim(($u->unit_name ?? '') . ' ' . ($u->short_name ?? ''));
            $uShort = strtoupper(trim((string) $u->short_name));
            $uName = strtoupper(trim((string) $u->unit_name));
            $isBaseTon = in_array($baseShortUpper, ['TON', 'MT'], true) || $baseNameUpper === 'TON';

            if ($isBaseTon) {
                if (preg_match('/(\d+(?:\.\d+)?)\s*(?:kg|kilo)/i', $text, $m)) {
                    return (float) $m[1] / 1000.0;
                }
                if ($uShort === 'KG' || $uName === 'KILOGRAM') {
                    return 0.001;
                }
                if ($uShort === 'GM' || str_contains($uName, 'GRAM')) {
                    return 0.000001;
                }
            }

            if ($baseShortUpper === 'KG' || $baseNameUpper === 'KILOGRAM') {
                if (preg_match('/(\d+(?:\.\d+)?)\s*(?:kg|kilo)/i', $text, $m)) {
                    return (float) $m[1];
                }
                if ($uShort === 'TON' || $uShort === 'MT' || $uName === 'TON') {
                    return 1000.0;
                }
            }

            if (preg_match('/(\d+(?:\.\d+)?)/', $text, $m)) {
                return (float) $m[1];
            }
            return 1.0;
        };

        $relatedUnits = $allActiveUnits->filter(function ($u) use ($product, $extraByUnitId, $isRelatedUnit) {
            if ((int) $u->id === (int) $product->unit_id) {
                return false;
            }
            return $extraByUnitId->has($u->id) || $isRelatedUnit($u);
        });

        $hasExtraUnits = $relatedUnits->isNotEmpty();
        $units = [];
        if ($product->unit_id) {
            $units[] = [
                'id' => (int) $product->unit_id,
                'name' => $baseName,
                'short' => $hasExtraUnits ? ($baseShort . ' (Loose)') : $baseShort,
                'factor' => 1.0,
                'is_base' => true,
            ];
        }

        foreach ($relatedUnits as $u) {
            $extra = $extraByUnitId->get($u->id);
            $uName = $extra?->unit_name ?: ($u->unit_name ?? 'Unit');
            $uShort = $extra?->unit_short_name ?: ($u->short_name ?? $uName);
            $factor = $extra ? (float) $extra->conversion_factor : $detectFactor($u);
            $units[] = [
                'id' => (int) $u->id,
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
            'price' => (float) $product->sale_price,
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

<form method="POST" action="{{ $isEdit ? route('sales.update', $sale) : route('sales.store') }}"
      class="sale-form invoice-form--compact js-sale-form">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    @include('sales.partials.flash')

    <script type="application/json" id="partyCatalogData">@json($partyCatalogData)</script>
    <script type="application/json" id="brokerCatalogData">@json($brokerCatalogData)</script>
    <script type="application/json" id="productCatalogData">@json($productCatalogData)</script>

    @if (! empty($sourceOrder))
        <input type="hidden" name="sale_order_id" value="{{ $sourceOrder->id }}">
        <section class="card" style="margin-bottom: 14px; border-color: #93c5fd; background: #eff6ff;">
            <div class="card-body card-body--compact" style="display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap;">
                <div>
                    <strong style="color: #1e40af;">Dispatching Sale Order {{ $sourceOrder->order_number }}</strong>
                    <div style="font-size: 0.82rem; color: #334155;">
                        Choose <strong>Fully Dispatched</strong> (all remaining qty) or <strong>Partially Dispatched</strong> (reduce item qty below; remaining qty stays pending on the order).
                    </div>
                </div>
                <div style="display: flex; align-items: center; gap: 12px;">
                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.84rem; font-weight: 600; cursor: pointer;">
                        <input type="radio" name="so_dispatch_mode" value="full" checked class="js-so-mode">
                        <span>Fully Dispatched</span>
                    </label>
                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.84rem; font-weight: 600; cursor: pointer;">
                        <input type="radio" name="so_dispatch_mode" value="partial" class="js-so-mode">
                        <span>Partially Dispatched</span>
                    </label>
                </div>
            </div>
        </section>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const qtyInputs = Array.from(document.querySelectorAll('#itemRows .js-qty'));
                const fullValues = qtyInputs.map(el => el.value);
                document.querySelectorAll('.js-so-mode').forEach(radio => {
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

    <div class="invoice-form-stack">
        <section class="card" aria-label="Sale header">
            <div class="card-body card-body--compact">
                <div class="invoice-header-row-top">
                    <div class="form-field">
                        <label for="partySearch" class="form-label">Customer <span class="required" aria-hidden="true">*</span></label>
                        <div class="search-combo">
                            <input type="search" id="partySearch"
                                   class="form-control search-combo-input js-party-search @error('party_id') is-invalid @enderror"
                                   value="{{ $selectedPartyLabel }}"
                                   placeholder="Search customer name, code or mobile..."
                                   autocomplete="off" required>
                            <input type="hidden" id="party_id" name="party_id" value="{{ $selectedPartyId }}">
                            <span class="search-combo-caret" aria-hidden="true">&#9662;</span>
                        </div>
                        @error('party_id') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="sale_date" class="form-label">Sale date <span class="required" aria-hidden="true">*</span></label>
                        <input type="date" id="sale_date" name="sale_date"
                               class="form-control @error('sale_date') is-invalid @enderror"
                               value="{{ $value('sale_date', now()->toDateString()) }}" required>
                        @error('sale_date') <p class="form-error">{{ $message }}</p> @enderror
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
                        <label for="gari_name" class="form-label">Vehicle / Gari Name</label>
                        <input type="text" id="gari_name" name="gari_name" maxlength="120"
                               class="form-control @error('gari_name') is-invalid @enderror"
                               value="{{ $value('gari_name') }}"
                               placeholder="e.g. Hino / Mazda">
                        @error('gari_name') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="notes" class="form-label">Notes / Hawala</label>
                        <input type="text" id="notes" name="notes" maxlength="1000"
                               class="form-control @error('notes') is-invalid @enderror"
                               value="{{ $value('notes') }}"
                               placeholder="Optional hawala / deal notes">
                        @error('notes') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <span class="form-label">Invoice #</span>
                        <div class="form-control form-control-static invoice-code-box">
                            <code class="record-code">{{ $sale->invoice_number }}</code>
                        </div>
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
                               value="{{ old('due_date', $sale->due_date?->format('Y-m-d')) }}">
                        @error('due_date') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="warehouse_id" class="form-label">Warehouse</label>
                        <select id="warehouse_id" name="warehouse_id" class="form-control @error('warehouse_id') is-invalid @enderror">
                            @foreach ($warehouses ?? collect() as $wh)
                                <option value="{{ $wh->id }}" @selected((int) old('warehouse_id', $sale->warehouse_id ?? ($defaultWarehouseId ?? null)) === $wh->id)>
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
                                   @checked((bool) old('is_pending_soda', $sale->is_pending_soda))>
                            <span>Pending Soda</span>
                        </label>
                        @error('is_pending_soda') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>
        </section>

        <section class="card" aria-label="Sale items" data-ask-packing="1">
            <div class="table-responsive excel-table-wrap">
                <table class="data-table item-table excel-item-table">
                    <thead>
                        @php
                            $saleLotsByProduct = \App\Models\WarehouseStock::query()
                                ->with('lot')
                                ->whereNotNull('lot_id')
                                ->where('quantity', '>', 0)
                                ->get()
                                ->filter(fn ($ws) => $ws->lot !== null)
                                ->groupBy('product_id')
                                ->map(fn ($g) => $g->map(fn ($ws) => [
                                    'id' => $ws->lot_id,
                                    'label' => $ws->lot->lot_number.' ('.number_format((float) $ws->quantity, 3).')',
                                ])->values());
                        @endphp
                        <script>
                            window.__saleLotsByProduct = @json($saleLotsByProduct);
                            function syncSaleRowLots(selectEl) {
                                var row = selectEl.closest('tr');
                                var pid = row ? (row.querySelector('.js-product-id')?.value || '') : '';
                                var currentVal = selectEl.value;
                                var lots = (window.__saleLotsByProduct && window.__saleLotsByProduct[pid]) || [];
                                selectEl.innerHTML = '<option value="">— No Lot —</option>';
                                lots.forEach(function (lot) {
                                    var opt = document.createElement('option');
                                    opt.value = lot.id;
                                    opt.textContent = lot.label;
                                    if (String(lot.id) === String(currentVal)) opt.selected = true;
                                    selectEl.appendChild(opt);
                                });
                            }
                            document.addEventListener('focusin', function (e) {
                                if (e.target.classList && e.target.classList.contains('js-lot-select')) {
                                    syncSaleRowLots(e.target);
                                }
                            });
                            document.addEventListener('mousedown', function (e) {
                                if (e.target.classList && e.target.classList.contains('js-lot-select')) {
                                    syncSaleRowLots(e.target);
                                }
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
                            <th scope="col" class="col-price">Sale Price</th>
                            <th scope="col" class="col-total text-right">Line Total</th>
                            <th scope="col" class="col-remove">&nbsp;</th>
                        </tr>
                    </thead>
                    <tbody id="itemRows">
                        @forelse ($rows as $index => $item)
                            @include('sales.partials._item-row', ['index' => $index, 'item' => $item, 'productsById' => $productsById])
                        @empty
                            @include('sales.partials._item-row', ['index' => 0, 'item' => null, 'productsById' => $productsById])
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
                @include('sales.partials._item-row', ['index' => '__INDEX__', 'item' => null, 'productsById' => $productsById])
            </template>
        </section>

        {{-- Bag vs Loose prompt modal when a packed product is selected --}}
        <div id="packingChoiceModal" role="dialog" aria-modal="true" aria-labelledby="packingChoiceTitle" hidden
             style="position: fixed; inset: 0; z-index: 1060; background: rgba(15, 23, 42, 0.52); display: none; align-items: center; justify-content: center; padding: 16px;">
            <div class="card" style="width: 100%; max-width: 420px; box-shadow: 0 20px 50px rgba(15, 23, 42, 0.28);">
                <div class="card-header" style="display: flex; align-items: center; justify-content: space-between;">
                    <div class="card-header-text">
                        <h3 class="card-title" id="packingChoiceTitle">Select Sale Packing</h3>
                        <p class="card-subtitle" id="packingChoiceProduct">Sell by Bag or Loose?</p>
                    </div>
                    <button type="button" class="btn btn-outline btn-sm" id="packingChoiceClose" aria-label="Close">&times;</button>
                </div>
                <div class="card-body" style="padding: 16px 20px;">
                    <div id="packingChoiceOptions" style="display: flex; flex-direction: column; gap: 10px;"></div>
                </div>
            </div>
        </div>

        <section class="card sale-totals-footer" aria-label="Sale totals">
            <div class="card-body card-body--compact">
                <div class="sale-footer-layout">
                    <div class="sale-footer-inputs" style="grid-template-columns: repeat(6, minmax(0, 1fr));">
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
                            <label for="packing_amount" class="form-label">Packing amount</label>
                            <input type="number" id="packing_amount" name="packing_amount"
                                   class="form-control js-packing-amount @error('packing_amount') is-invalid @enderror"
                                   value="{{ $value('packing_amount', 0) }}" step="0.01" min="0" inputmode="decimal">
                            @error('packing_amount') <p class="form-error">{{ $message }}</p> @enderror
                        </div>

                        <div class="form-field">
                            <label for="paid_amount" class="form-label">Paid amount (0 = credit)</label>
                            <input type="number" id="paid_amount" name="paid_amount"
                                   class="form-control js-paid @error('paid_amount') is-invalid @enderror"
                                   value="{{ $value('paid_amount', 0) }}" step="0.01" min="0" inputmode="decimal">
                            @error('paid_amount') <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="sale-footer-summary">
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
                            <strong id="summaryCharges">{{ number_format((float) $value('freight_charges', 0) + (float) $value('other_charges', 0) + (float) $value('packing_amount', 0), 2) }}</strong>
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
                            <strong id="summaryBrokerCommission">{{ number_format((float) ($sale->broker_commission_amount ?? 0), 2) }}</strong>
                        </div>
                        <div class="summary-chip summary-chip--status">
                            <span>Status</span>
                            <span id="summaryPaymentStatus" class="pay-badge pay-badge--unpaid">Unpaid</span>
                        </div>
                    </div>

                    <div class="sale-footer-actions">
                        <a href="{{ route('sales.index') }}" class="btn btn-outline btn-sm">Cancel</a>
                        <button type="submit" class="btn btn-primary btn-sm js-submit-btn">
                            <span class="submit-label">{{ $isEdit ? 'Save changes' : 'Record sale' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </section>
    </div>
</form>
