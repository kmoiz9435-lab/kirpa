@php
    $isEdit = $return->exists;
    $value = fn (string $field, mixed $default = null) => old($field, $default ?? $return->{$field});
    $selectedSettlement = (string) $value('settlement', 'invoice_adjustment');
    $invoiceId = (int) ($invoice?->id ?? 0);
@endphp

<form method="POST" action="{{ $action }}" class="return-form js-return-form"
      data-invoice-url="{{ $invoiceUrl }}" data-id-field="{{ $idField }}" data-kind="{{ $kind }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    @include('returns.partials.flash')

    <div class="sale-form-grid">
        <div class="sale-form-main">
            <section class="card" aria-label="Return header">
                <div class="card-header">
                    <div class="card-header-text">
                        <h2 class="card-title">Return Details</h2>
                        <p class="card-subtitle">Select the original invoice and describe this return.</p>
                    </div>
                </div>
                <div class="card-body">
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="invoiceSelect" class="form-label">{{ $invoiceLabel }} <span class="required" aria-hidden="true">*</span></label>
                            <select id="invoiceSelect" name="{{ $invoiceParam }}" class="form-control js-invoice-select @error($invoiceParam) is-invalid @enderror" required @disabled($isEdit)>
                                <option value="">Select {{ strtolower($invoiceLabel) }}</option>
                                @foreach ($invoices as $option)
                                    <option value="{{ $option->id }}"
                                            data-number="{{ $option->invoice_number }}"
                                            @selected($invoiceId === $option->id)>{{ $option->invoice_number }} — {{ $option->party?->party_name }} ({{ number_format((float) $option->due_amount, 2) }} due)</option>
                                @endforeach
                            </select>
                            @error($invoiceParam) <p class="form-error">{{ $message }}</p> @enderror
                        </div>

                        @if ($kind === 'sale')
                            @php
                                $warehouses = \App\Models\Warehouse::query()->where('status', 'active')->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'is_default']);
                                $selectedWarehouseId = (int) $value('warehouse_id', $invoice?->warehouse_id ?: ($warehouses->firstWhere('is_default', true)?->id ?? 0));
                            @endphp
                            <div class="form-field">
                                <label for="warehouse_id" class="form-label">Warehouse</label>
                                <select id="warehouse_id" name="warehouse_id" class="form-control @error('warehouse_id') is-invalid @enderror">
                                    @foreach ($warehouses as $wh)
                                        <option value="{{ $wh->id }}" @selected($selectedWarehouseId === (int) $wh->id)>{{ $wh->name }}</option>
                                    @endforeach
                                </select>
                                @error('warehouse_id') <p class="form-error">{{ $message }}</p> @enderror
                            </div>
                        @endif

                        <div class="form-field">
                            <label for="return_number" class="form-label">Return number</label>
                            <div class="form-control form-control-static"><code class="record-code">{{ $return->return_number }}</code></div>
                            <p class="form-help">Generated automatically and unique.</p>
                        </div>

                        <div class="form-field">
                            <label for="return_date" class="form-label">Return date <span class="required" aria-hidden="true">*</span></label>
                            <input type="date" id="return_date" name="return_date"
                                   class="form-control @error('return_date') is-invalid @enderror"
                                   value="{{ $value('return_date', now()->toDateString()) }}" required>
                            @error('return_date') <p class="form-error">{{ $message }}</p> @enderror
                        </div>

                        <div class="form-field form-field--wide">
                            <label for="reason" class="form-label">Return reason <span class="required" aria-hidden="true">*</span></label>
                            <input type="text" id="reason" name="reason" maxlength="120"
                                   class="form-control @error('reason') is-invalid @enderror"
                                   value="{{ $value('reason') }}" placeholder="e.g. damaged goods, wrong item, quality issue" required>
                            @error('reason') <p class="form-error">{{ $message }}</p> @enderror
                        </div>

                        <div class="form-field">
                            <label for="settlement" class="form-label">Settlement method <span class="required" aria-hidden="true">*</span></label>
                            <select id="settlement" name="settlement" class="form-control js-settlement @error('settlement') is-invalid @enderror" required>
                                @foreach ($settlements as $settlementValue => $settlementLabel)
                                    <option value="{{ $settlementValue }}" @selected($selectedSettlement === $settlementValue)>{{ $settlementLabel }}</option>
                                @endforeach
                            </select>
                            @error('settlement') <p class="form-error">{{ $message }}</p> @enderror
                        </div>

                        <div class="form-field js-account-field" style="{{ in_array($selectedSettlement, ['cash_refund', 'bank_refund'], true) ? '' : 'display: none;' }}">
                            <label for="account_id" class="form-label">Refund account <span class="required" aria-hidden="true">*</span></label>
                            <select id="account_id" name="account_id" class="form-control @error('account_id') is-invalid @enderror">
                                <option value="">Select account</option>
                                @foreach ($accounts as $account)
                                    <option value="{{ $account->id }}" data-type="{{ $account->account_type }}"
                                            @selected((int) $value('account_id') === $account->id)>{{ $account->account_name }} ({{ ucfirst($account->account_type) }})</option>
                                @endforeach
                            </select>
                            @error('account_id') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Cash refunds decrease cash; bank refunds decrease bank.</p> @enderror
                        </div>
                    </div>

                    <div class="form-field form-field--wide">
                        <label for="notes" class="form-label">Return notes</label>
                        <textarea id="notes" name="notes" rows="2" maxlength="1000"
                                  class="form-control @error('notes') is-invalid @enderror"
                                  placeholder="Optional notes printed on the voucher">{{ $value('notes') }}</textarea>
                        @error('notes') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            <section class="card" aria-label="Returned products">
                <div class="card-header">
                    <div class="card-header-text">
                        <h2 class="card-title">Returned Products</h2>
                        <p class="card-subtitle">{{ $partyLabel }} and sold products are loaded from the selected invoice.</p>
                    </div>
                </div>

                <div class="return-party" id="returnParty">
                    @if ($invoice)
                        <span class="record-name">{{ $invoice->party?->party_name ?? '—' }}</span>
                        <span class="record-subtitle">{{ $invoice->party?->party_code }} · {{ $invoice->invoice_number }} · {{ $invoice->{$kind === 'sale' ? 'sale_date' : 'purchase_date'}?->format('d M Y') }}</span>
                    @else
                        <span class="record-subtitle">Select an invoice to load its products.</span>
                    @endif
                </div>

                <div class="product-picker">
                    <div class="filter-field filter-field--search">
                        <label for="returnProductSearch" class="sr-only">Search products</label>
                        <input type="search" id="returnProductSearch" class="filter-input filter-input--search"
                               placeholder="Search invoice products" autocomplete="off">
                    </div>
                    <select id="returnProductResults" class="form-control product-results" size="3" aria-label="Matching invoice products"></select>
                    <button type="button" class="btn btn-outline btn-sm" id="addReturnProduct">Add selected product</button>
                </div>

                <div class="table-responsive">
                    <table class="data-table item-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Unit</th>
                                <th class="text-right">Available</th>
                                <th class="text-right">{{ $priceLabel }}</th>
                                <th class="text-right">Qty to return</th>
                                <th>Condition</th>
                                <th class="text-right">Line amount</th>
                                <th class="col-remove">&nbsp;</th>
                            </tr>
                        </thead>
                        <tbody id="returnItemRows">
                            @foreach ($lines as $index => $line)
                                @if (! empty($line['selected']) || (float) ($line['quantity'] ?? 0) > 0)
                                    @include('returns.partials._line-row', ['index' => $index, 'line' => $line, 'idField' => $idField])
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @error('items') <p class="form-error item-error">{{ $message }}</p> @enderror
                @error('items.*.quantity') <p class="form-error item-error">{{ $message }}</p> @enderror

                <template id="returnLineTemplate">
                    @include('returns.partials._line-row', ['index' => '__INDEX__', 'line' => null, 'idField' => $idField])
                </template>
            </section>
        </div>

        <aside class="sale-form-side">
            <section class="card" aria-label="Return totals">
                <div class="card-header">
                    <div class="card-header-text">
                        <h2 class="card-title">Return Summary</h2>
                        <p class="card-subtitle">Amounts are recalculated by the server from the original invoice.</p>
                    </div>
                </div>
                <div class="card-body">
                    <div class="return-party-totals" id="returnInvoiceTotals">
                        @if ($invoice)
                            <p><span>Invoice total</span><strong>{{ number_format((float) $invoice->grand_total, 2) }}</strong></p>
                            <p><span>Outstanding</span><strong>{{ number_format((float) $invoice->due_amount, 2) }}</strong></p>
                        @else
                            <p><span>Invoice total</span><strong>—</strong></p>
                            <p><span>Outstanding</span><strong>—</strong></p>
                        @endif
                    </div>

                    <dl class="total-list total-list--result">
                        <div><dt>Selected quantity</dt><dd id="returnQtyTotal">0.000</dd></div>
                        <div class="total-grand"><dt>Return amount</dt><dd id="returnAmountTotal">0.00</dd></div>
                    </dl>

                    <div class="return-help">
                        <p>Damaged goods are recorded on the line and in the stock movement note. This inventory stores one on-hand quantity per product, so both conditions return to that quantity.</p>
                        <p>Invoice adjustments reduce the outstanding balance. Refunds move cash or bank only; the receivable/payable is unchanged.</p>
                    </div>
                </div>
            </section>
        </aside>
    </div>

    <div class="form-footer">
        <a href="{{ $cancelUrl }}" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-primary js-submit-btn">
            <span class="submit-label">{{ $isEdit ? 'Save changes' : 'Approve & post return' }}</span>
        </button>
    </div>
</form>
