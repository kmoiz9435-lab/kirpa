@extends('layouts.admin')

@php
    $isEdit = isset($cleaning) && $cleaning->exists;
    $pageHeading = $isEdit ? ('Edit Pending Batch '.$cleaning->batch_number) : 'Stock Cleaning & Processing Wizard';
@endphp

@section('title', ($isEdit ? 'Edit '.$cleaning->batch_number : 'New Cleaning & Processing Wizard').' — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'Cleaning, Dal Milling & Bag/Loose Packing Wizard')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock-cleaning.css') }}?v={{ filemtime(public_path('assets/css/stock-cleaning.css')) }}">
@endpush

@section('content')
    <x-admin.page-header :title="$pageHeading" subtitle="Save as Pending to pack/mill later, or Complete &amp; Close Batch to update stock.">
        <x-slot:actions>
            <div class="quick-actions">
                <button type="button" class="btn btn-outline" id="cleaningHelpBtn" aria-haspopup="dialog" aria-controls="cleaningHelpModal" title="How stock cleaning works">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align: -2px; margin-right: 4px;">
                        <circle cx="12" cy="12" r="10" />
                        <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3" />
                        <line x1="12" y1="17" x2="12.01" y2="17" />
                    </svg>
                    How it works
                </button>
                <a href="{{ route('products.create') }}" class="btn btn-outline">+ New Product</a>
                <a href="{{ route('stock.cleanings.index') }}" class="btn btn-outline">&larr; Cleaning History</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card stock-form-card" aria-label="Stock cleaning wizard">
        <div class="card-body">
            @include('stock.partials.flash')

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    <ul style="margin: 0; padding-left: 18px;">
                        @foreach ($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- 3-Step Wizard Stepper --}}
            <div class="wizard-steps" role="tablist" aria-label="Processing stages">
                <button type="button" class="wizard-step-btn is-active" data-step-btn="1" role="tab" aria-selected="true">
                    <span class="wizard-step-num">1</span>
                    <span class="wizard-step-meta">
                        <span class="wizard-step-title">Cleaning</span>
                        <span class="wizard-step-sub">Raw &rarr; Cleaned + Curancet</span>
                    </span>
                </button>
                <button type="button" class="wizard-step-btn" data-step-btn="2" role="tab" aria-selected="false">
                    <span class="wizard-step-num">2</span>
                    <span class="wizard-step-meta">
                        <span class="wizard-step-title">Dal / Milling (Optional)</span>
                        <span class="wizard-step-sub">Cleaned &rarr; Dal + Chilka</span>
                    </span>
                </button>
                <button type="button" class="wizard-step-btn" data-step-btn="3" role="tab" aria-selected="false">
                    <span class="wizard-step-num">3</span>
                    <span class="wizard-step-meta">
                        <span class="wizard-step-title">Packing (Bag / Loose)</span>
                        <span class="wizard-step-sub">Bag weight &amp; count</span>
                    </span>
                </button>
            </div>

            <form method="POST" action="{{ $isEdit ? route('stock.cleanings.update', $cleaning) : route('stock.cleanings.store') }}" class="stock-form" id="stockCleaningForm">
                @csrf
                @if ($isEdit)
                    @method('PUT')
                @endif

                {{-- STEP 1: CLEANING --}}
                <div class="wizard-panel" data-step-panel="1">
                    <div class="cleaning-grid-4">
                        <div class="form-field">
                            <label for="cleaning_date" class="form-label">Cleaning Date <span class="required">*</span></label>
                            <input type="date" id="cleaning_date" name="cleaning_date"
                                   class="form-control @error('cleaning_date') is-invalid @enderror"
                                   value="{{ old('cleaning_date', $cleaning->cleaning_date?->format('Y-m-d') ?? now()->toDateString()) }}" required>
                        </div>

                        <div class="form-field cleaning-span-2">
                            <label for="source_product_id" class="form-label">Product to Clean (Raw &amp; Cleaned) <span class="required">*</span></label>
                            @include('stock.cleanings._product-combo', [
                                'name' => 'source_product_id',
                                'id' => 'source_product_id',
                                'products' => $products,
                                'selectedId' => old('source_product_id', $cleaning->source_product_id ?? $selectedSourceId),
                                'placeholder' => 'Search product (use ↑↓ arrows)...',
                                'required' => true,
                            ])
                            <input type="hidden" name="cleaned_product_id" id="cleaned_product_id" value="{{ old('cleaned_product_id', $cleaning->cleaned_product_id ?? old('source_product_id', $selectedSourceId)) }}">
                        </div>

                        <div class="form-field">
                            <span class="form-label">Available Stock</span>
                            <div class="form-control form-control-static" id="availableRawDisplay">—</div>
                        </div>
                    </div>

                    <div class="cleaning-grid-4">
                        <div class="form-field">
                            <label for="input_quantity" class="form-label">Qty to Clean <span class="required">*</span></label>
                            <input type="number" id="input_quantity" name="input_quantity"
                                   class="form-control @error('input_quantity') is-invalid @enderror"
                                   value="{{ old('input_quantity', $cleaning->input_quantity) }}" step="0.001" min="0.001" required inputmode="decimal" placeholder="0.000">
                        </div>

                        <div class="form-field">
                            <span class="form-label">Total Child Output</span>
                            <div class="form-control form-control-static" id="totalOutputDisplay">0.000</div>
                        </div>

                        <div class="form-field">
                            <span class="form-label">Cleaning Wastage</span>
                            <div class="form-control form-control-static" id="wastageDisplay">0.000</div>
                            <p class="form-help" id="cleaningWarning" hidden style="color: #b91c1c;">Outputs exceed raw input.</p>
                        </div>

                        <div class="form-field">
                            <label for="notes" class="form-label">Notes (optional)</label>
                            <input type="text" id="notes" name="notes" class="form-control" value="{{ old('notes', $cleaning->notes) }}" maxlength="1000" placeholder="Shift / machine / remarks...">
                        </div>
                    </div>

                    <input type="hidden" id="cleaned_quantity" name="cleaned_quantity" value="{{ old('cleaned_quantity', $cleaning->cleaned_quantity ?? 0) }}">
                    <input type="hidden" id="byproduct_quantity" name="byproduct_quantity" value="{{ old('byproduct_quantity', $cleaning->byproduct_quantity ?? 0) }}">

                    @php
                        $initialOutputs = old('outputs');
                        if (! is_array($initialOutputs)) {
                            if ($cleaning->relationLoaded('outputs') && $cleaning->outputs->isNotEmpty()) {
                                $initialOutputs = $cleaning->outputs->map(fn ($o) => [
                                    'product_id' => $o->product_id,
                                    'output_type' => $o->output_type,
                                    'quantity' => $o->quantity,
                                ])->values()->all();
                            } elseif ($cleaning->exists) {
                                $initialOutputs = [];
                                if ((float) $cleaning->cleaned_quantity > 0) {
                                    $initialOutputs[] = [
                                        'product_id' => $cleaning->cleaned_product_id ?: $cleaning->source_product_id,
                                        'output_type' => 'cleaned',
                                        'quantity' => $cleaning->cleaned_quantity,
                                    ];
                                }
                                if ($cleaning->byproduct_product_id && (float) $cleaning->byproduct_quantity > 0) {
                                    $initialOutputs[] = [
                                        'product_id' => $cleaning->byproduct_product_id,
                                        'output_type' => 'byproduct',
                                        'quantity' => $cleaning->byproduct_quantity,
                                    ];
                                }
                            }
                        }
                        if (empty($initialOutputs)) {
                            $initialOutputs = [['product_id' => '', 'output_type' => 'cleaned', 'quantity' => '']];
                        }
                    @endphp

                    <div style="margin-top: 14px; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; background: #f8fafc;">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px;">
                            <div>
                                <div style="font-weight: 600; font-size: 14px; color: #0f172a;">Child Output Products</div>
                                <div style="font-size: 12px; color: #64748b;">Add one or more child products produced from the parent product (Cleaned, Dal, Curancet / Chilka). Each child product's stock will increase on completion.</div>
                            </div>
                            <button type="button" id="addOutputRowBtn" class="btn btn-secondary" style="white-space: nowrap;">+ Add Output Product</button>
                        </div>

                        <div class="table-responsive">
                            <table class="data-table" id="outputsTable" style="margin: 0; background: #fff;">
                                <thead>
                                    <tr>
                                        <th style="width: 46%;">Child Product <span class="required">*</span></th>
                                        <th style="width: 24%;">Output Type</th>
                                        <th style="width: 22%;">Quantity <span class="required">*</span></th>
                                        <th style="width: 8%;"></th>
                                    </tr>
                                </thead>
                                <tbody id="outputsTableBody">
                                    @foreach ($initialOutputs as $idx => $outRow)
                                        <tr class="output-row">
                                            <td>
                                                <select name="outputs[{{ $idx }}][product_id]" class="form-control output-product-select" required>
                                                    <option value="">Select child product...</option>
                                                    @foreach ($products as $p)
                                                        <option value="{{ $p->id }}" @selected((string) ($outRow['product_id'] ?? '') === (string) $p->id)>
                                                            {{ $p->product_name }} ({{ $p->item_code }}) — {{ $p->unit?->short_name ?? 'Unit' }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td>
                                                <select name="outputs[{{ $idx }}][output_type]" class="form-control output-type-select">
                                                    <option value="cleaned" @selected(($outRow['output_type'] ?? 'cleaned') === 'cleaned')>Cleaned</option>
                                                    <option value="dal" @selected(($outRow['output_type'] ?? '') === 'dal')>Dal / Grade</option>
                                                    <option value="byproduct" @selected(($outRow['output_type'] ?? '') === 'byproduct')>Curancet / Byproduct</option>
                                                </select>
                                            </td>
                                            <td>
                                                <input type="number" name="outputs[{{ $idx }}][quantity]" class="form-control output-qty-input"
                                                       value="{{ $outRow['quantity'] ?? '' }}" step="0.001" min="0.001" required inputmode="decimal" placeholder="0.000">
                                            </td>
                                            <td class="text-right">
                                                <button type="button" class="btn btn-secondary remove-output-row" title="Remove row" style="padding: 6px 10px;">&times;</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- STEP 2: OPTIONAL DAL / MILLING --}}
                @php $millingChecked = (bool) old('has_milling', $cleaning->has_milling); @endphp
                <div class="wizard-panel" data-step-panel="2" hidden>
                    <div class="milling-toggle-card">
                        <label class="milling-toggle-label" for="has_milling">
                            <input type="checkbox" id="has_milling" name="has_milling" value="1" @checked($millingChecked)>
                            <span>Send Cleaned Stock to 3rd Section (Dal Milling)?</span>
                        </label>
                        <span class="form-help">Optional — skip this step if you are selling Cleaned stock directly.</span>
                    </div>

                    <div id="millingFieldsWrap" @if (! $millingChecked) hidden @endif>
                        <div class="cleaning-grid-4">
                            <div class="form-field">
                                <label for="milled_input_quantity" class="form-label">Qty for Dal Milling <span class="required">*</span></label>
                                <input type="number" id="milled_input_quantity" name="milled_input_quantity"
                                       class="form-control" value="{{ old('milled_input_quantity', $cleaning->milled_input_quantity ?? 0) }}" step="0.001" min="0" inputmode="decimal">
                            </div>

                            <div class="form-field">
                                <label for="dal_product_id" class="form-label">Dal Output Product <span class="required">*</span></label>
                                @include('stock.cleanings._product-combo', [
                                    'name' => 'dal_product_id',
                                    'id' => 'dal_product_id',
                                    'products' => $products,
                                    'selectedId' => old('dal_product_id', $cleaning->dal_product_id),
                                    'placeholder' => 'Search Dal product...',
                                    'allowEmpty' => true,
                                    'emptyLabel' => 'Select Dal product',
                                ])
                            </div>

                            <div class="form-field">
                                <label for="dal_quantity" class="form-label">Dal Output Qty <span class="required">*</span></label>
                                <input type="number" id="dal_quantity" name="dal_quantity"
                                       class="form-control" value="{{ old('dal_quantity', $cleaning->dal_quantity ?? 0) }}" step="0.001" min="0" inputmode="decimal">
                            </div>

                            <div class="form-field">
                                <span class="form-label">Milling Wastage</span>
                                <div class="form-control form-control-static" id="millingWastageDisplay">0.000</div>
                            </div>
                        </div>

                        <div class="cleaning-grid-3">
                            <div class="form-field">
                                <label for="dal_byproduct_product_id" class="form-label">Dal Byproduct / Chilka Product</label>
                                @include('stock.cleanings._product-combo', [
                                    'name' => 'dal_byproduct_product_id',
                                    'id' => 'dal_byproduct_product_id',
                                    'products' => $products,
                                    'selectedId' => old('dal_byproduct_product_id', $cleaning->dal_byproduct_product_id),
                                    'placeholder' => 'Search chilka / byproduct...',
                                    'allowEmpty' => true,
                                    'emptyLabel' => 'None',
                                ])
                            </div>

                            <div class="form-field">
                                <label for="dal_byproduct_quantity" class="form-label">Dal Byproduct Qty</label>
                                <input type="number" id="dal_byproduct_quantity" name="dal_byproduct_quantity"
                                       class="form-control" value="{{ old('dal_byproduct_quantity', $cleaning->dal_byproduct_quantity ?? 0) }}" step="0.001" min="0" inputmode="decimal">
                            </div>

                            <div class="form-field">
                                <span class="form-label">Remaining Cleaned Stock</span>
                                <div class="form-control form-control-static" id="remainingCleanedDisplay">0.000</div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- STEP 3: PACKING (BAG VS LOOSE) --}}
                <div class="wizard-panel" data-step-panel="3" hidden>
                    @php $packMode = old('packing_mode', $cleaning->packing_mode ?? 'loose'); @endphp
                    <div class="packing-mode-pills" role="radiogroup" aria-label="Packing mode">
                        <label class="packing-mode-pill">
                            <input type="radio" name="packing_mode" value="loose" @checked($packMode === 'loose')>
                            <span>Keep All Loose</span>
                        </label>
                        <label class="packing-mode-pill">
                            <input type="radio" name="packing_mode" value="bag" @checked($packMode === 'bag')>
                            <span>Pack in Bags</span>
                        </label>
                        <label class="packing-mode-pill">
                            <input type="radio" name="packing_mode" value="both" @checked($packMode === 'both')>
                            <span>Split: Bags + Loose</span>
                        </label>
                    </div>

                    <div class="cleaning-grid-4">
                        <div class="form-field">
                            <span class="form-label">Final Output Available</span>
                            <div class="form-control form-control-static" id="packableQtyDisplay">0.000</div>
                        </div>

                        <div class="form-field" id="bagWeightField" @if ($packMode === 'loose') hidden @endif>
                            <label for="bag_weight" class="form-label">Weight per Bag (KG) <span class="required">*</span></label>
                            <input type="number" id="bag_weight" name="bag_weight"
                                   class="form-control" value="{{ old('bag_weight', $cleaning->bag_weight ?? 25) }}" step="0.001" min="0.001" inputmode="decimal" placeholder="e.g. 25 or 50">
                        </div>

                        <div class="form-field" id="bagCountField" @if ($packMode === 'loose') hidden @endif>
                            <label for="bag_count" class="form-label">Number of Bags <span class="required">*</span></label>
                            <input type="number" id="bag_count" name="bag_count"
                                   class="form-control" value="{{ old('bag_count', $cleaning->bag_count ?? 0) }}" step="1" min="0" inputmode="numeric">
                        </div>

                        <div class="form-field">
                            <span class="form-label">Packed / Loose Breakdown</span>
                            <div class="form-control form-control-static" id="packingBreakdownDisplay">All Loose</div>
                        </div>
                    </div>

                    <p class="form-help">
                        When Bag packing is used with a Bag Weight (e.g. 25 KG), the Sales screen will automatically ask whether to sell in <strong>Bag (25 KG)</strong> or <strong>KG (Loose)</strong>.
                    </p>
                </div>

                {{-- Wizard Navigation Footer --}}
                <div class="wizard-footer">
                    <button type="button" class="btn btn-outline" id="wizardPrevBtn" hidden>&larr; Previous</button>
                    <div class="wizard-footer-right">
                        <a href="{{ route('stock.cleanings.index') }}" class="btn btn-outline">Cancel</a>
                        <button type="submit" name="save_mode" value="pending" class="btn btn-outline">Save as Pending</button>
                        <button type="button" class="btn btn-primary" id="wizardNextBtn">Next Step &rarr;</button>
                        <button type="submit" name="save_mode" value="complete" class="btn btn-primary" id="submitCleaningBtn" hidden>Complete &amp; Close Batch</button>
                    </div>
                </div>
            </form>
        </div>
    </section>

    {{-- How Stock Cleaning Works Modal --}}
    <div id="cleaningHelpModal" role="dialog" aria-modal="true" aria-labelledby="cleaningHelpTitle" hidden
         style="position: fixed; inset: 0; z-index: 1050; background: rgba(15, 23, 42, 0.55); display: none; align-items: center; justify-content: center; padding: 16px;">
        <div class="card" style="width: 100%; max-width: 640px; max-height: 90vh; overflow-y: auto; box-shadow: 0 20px 50px rgba(15, 23, 42, 0.28);">
            <div class="card-header" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                <div class="card-header-text">
                    <h2 class="card-title" id="cleaningHelpTitle">How Stock Cleaning &amp; Packing Works</h2>
                    <p class="card-subtitle">3-Step Wizard: Cleaning &rarr; Dal Milling &rarr; Bag / Loose Packing</p>
                </div>
                <button type="button" class="btn btn-outline btn-sm" id="cleaningHelpClose" aria-label="Close guide">&times; Close</button>
            </div>
            <div class="card-body" style="padding: 18px 20px; font-size: 0.9rem; line-height: 1.6; color: var(--text-primary);">
                <ol style="margin: 0 0 14px; padding-left: 20px;">
                    <li><strong>Step 1 — Cleaning:</strong> Raw purchased product select karein (search box se naam ya SKU likh kar dhundein). Cleaned product aur Curancet product alag-alag select karein; baaqi farq Wastage mein record hoga.</li>
                    <li><strong>Step 2 — Dal / Milling (Optional):</strong> Agar cleaned maal ko mazeed 3rd section mein Dal banane bhejna hai to checkbox on karein, Dal output aur Chilka/Byproduct daalein.</li>
                    <li><strong>Step 3 — Packing (Bag vs Loose):</strong> Final maal ko Loose rakhna hai ya Bags mein pack karna hai wo chunein. Bag packing mein <strong>Weight per Bag</strong> lazmi likhein (e.g. 25 KG ya 50 KG).</li>
                    <li><strong>Sales Integration:</strong> Jab Bag weight save ho jata hai, to Sale banate waqt system khud <strong>KG (Loose)</strong> aur <strong>Bag (25 KG)</strong> dono options dikhata hai!</li>
                </ol>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Searchable Product Comboboxes
    document.querySelectorAll('[data-product-combo]').forEach(function (combo) {
        const hiddenInput = combo.querySelector('.js-combo-value');
        const searchInput = combo.querySelector('.js-combo-search');
        const toggleBtn = combo.querySelector('.js-combo-toggle');
        const list = combo.querySelector('.js-combo-list');
        const options = Array.from(combo.querySelectorAll('.js-combo-option'));
        const emptyMsg = combo.querySelector('.js-combo-empty');

        let activeIndex = -1;

        function visibleOptions() {
            return options.filter(opt => !opt.hidden);
        }

        function highlightOption(idx) {
            const vis = visibleOptions();
            options.forEach(o => o.classList.remove('is-active'));
            if (vis.length === 0) {
                activeIndex = -1;
                return;
            }
            activeIndex = Math.max(0, Math.min(vis.length - 1, idx));
            const target = vis[activeIndex];
            target.classList.add('is-active');
            target.scrollIntoView({ block: 'nearest' });
        }

        function selectOption(opt) {
            if (!opt) return;
            options.forEach(o => o.classList.remove('is-selected', 'is-active'));
            opt.classList.add('is-selected');
            hiddenInput.value = opt.dataset.id || '';
            hiddenInput.dataset.quantity = opt.dataset.quantity || '0';
            hiddenInput.dataset.unit = opt.dataset.unit || '';
            searchInput.value = opt.dataset.label || '';
            list.hidden = true;
            activeIndex = -1;
            hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function filterList(term) {
            const q = (term || '').trim().toLowerCase();
            let visible = 0;
            options.forEach(function (opt) {
                const match = !q || (opt.dataset.search || '').includes(q);
                opt.hidden = !match;
                if (match) visible++;
            });
            if (emptyMsg) emptyMsg.hidden = visible > 0;
            activeIndex = visible > 0 ? 0 : -1;
            highlightOption(activeIndex);
        }

        function openList() {
            document.querySelectorAll('.js-combo-list').forEach(function (other) {
                if (other !== list) other.hidden = true;
            });
            filterList('');
            list.hidden = false;
        }

        searchInput.addEventListener('focus', openList);
        searchInput.addEventListener('input', function () {
            list.hidden = false;
            filterList(searchInput.value);
            if (!searchInput.value.trim()) {
                hiddenInput.value = '';
                hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (list.hidden) {
                    openList();
                } else {
                    highlightOption(activeIndex + 1);
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (list.hidden) {
                    openList();
                } else {
                    highlightOption(activeIndex - 1);
                }
            } else if (e.key === 'Enter' && !list.hidden) {
                const vis = visibleOptions();
                if (activeIndex >= 0 && vis[activeIndex]) {
                    e.preventDefault();
                    selectOption(vis[activeIndex]);
                }
            } else if (e.key === 'Escape' && !list.hidden) {
                e.preventDefault();
                list.hidden = true;
            }
        });
        toggleBtn.addEventListener('click', function () {
            if (list.hidden) {
                openList();
                searchInput.focus();
            } else {
                list.hidden = true;
            }
        });

        options.forEach(function (opt) {
            opt.addEventListener('click', function () {
                selectOption(opt);
            });
        });

        const pre = options.find(o => o.classList.contains('is-selected'));
        if (pre) {
            hiddenInput.dataset.quantity = pre.dataset.quantity || '0';
            hiddenInput.dataset.unit = pre.dataset.unit || '';
        }

        document.addEventListener('click', function (e) {
            if (!combo.contains(e.target)) {
                list.hidden = true;
            }
        });
    });

    // 2. Wizard Navigation
    let currentStep = 1;
    const stepBtns = document.querySelectorAll('[data-step-btn]');
    const stepPanels = document.querySelectorAll('[data-step-panel]');
    const prevBtn = document.getElementById('wizardPrevBtn');
    const nextBtn = document.getElementById('wizardNextBtn');
    const submitBtn = document.getElementById('submitCleaningBtn');

    function showStep(step) {
        currentStep = Math.max(1, Math.min(3, step));
        stepPanels.forEach(p => {
            p.hidden = Number(p.dataset.stepPanel) !== currentStep;
        });
        stepBtns.forEach(b => {
            const s = Number(b.dataset.stepBtn);
            b.classList.toggle('is-active', s === currentStep);
            b.classList.toggle('is-done', s < currentStep);
            b.setAttribute('aria-selected', s === currentStep ? 'true' : 'false');
        });
        prevBtn.hidden = currentStep === 1;
        nextBtn.hidden = currentStep === 3;
        submitBtn.hidden = currentStep !== 3;
        recalcAll();
    }

    stepBtns.forEach(b => b.addEventListener('click', () => showStep(Number(b.dataset.stepBtn))));
    prevBtn.addEventListener('click', () => showStep(currentStep - 1));
    nextBtn.addEventListener('click', () => showStep(currentStep + 1));

    // 3. Live Calculations
    const sourceHidden = document.getElementById('source_product_id');
    const cleanedHidden = document.getElementById('cleaned_product_id');
    const availableDisplay = document.getElementById('availableRawDisplay');
    const inputQty = document.getElementById('input_quantity');
    const cleanedQty = document.getElementById('cleaned_quantity');
    const byproductQty = document.getElementById('byproduct_quantity');
    const totalOutputDisplay = document.getElementById('totalOutputDisplay');
    const wastageDisplay = document.getElementById('wastageDisplay');
    const warning = document.getElementById('cleaningWarning');
    const outputsBody = document.getElementById('outputsTableBody');
    const addOutputRowBtn = document.getElementById('addOutputRowBtn');

    const hasMilling = document.getElementById('has_milling');
    const millingWrap = document.getElementById('millingFieldsWrap');
    const milledInputQty = document.getElementById('milled_input_quantity');
    const dalQty = document.getElementById('dal_quantity');
    const dalByproductQty = document.getElementById('dal_byproduct_quantity');
    const millingWastageDisplay = document.getElementById('millingWastageDisplay');
    const remainingCleanedDisplay = document.getElementById('remainingCleanedDisplay');

    const packingRadios = document.querySelectorAll('input[name="packing_mode"]');
    const bagWeightField = document.getElementById('bagWeightField');
    const bagCountField = document.getElementById('bagCountField');
    const bagWeightInput = document.getElementById('bag_weight');
    const bagCountInput = document.getElementById('bag_count');
    const packableQtyDisplay = document.getElementById('packableQtyDisplay');
    const packingBreakdownDisplay = document.getElementById('packingBreakdownDisplay');

    function updateAvailable() {
        if (cleanedHidden) {
            cleanedHidden.value = sourceHidden.value || '';
        }
        if (!sourceHidden.value) {
            availableDisplay.textContent = '—';
            return;
        }
        const qty = parseFloat(sourceHidden.dataset.quantity || '0');
        const unit = sourceHidden.dataset.unit ? ' ' + sourceHidden.dataset.unit : '';
        availableDisplay.textContent = qty.toFixed(3) + unit;
    }

    function reindexOutputRows() {
        const rows = outputsBody ? outputsBody.querySelectorAll('.output-row') : [];
        rows.forEach((row, idx) => {
            const prodSel = row.querySelector('.output-product-select');
            const typeSel = row.querySelector('.output-type-select');
            const qtyInp = row.querySelector('.output-qty-input');
            const rmBtn = row.querySelector('.remove-output-row');
            if (prodSel) prodSel.name = `outputs[${idx}][product_id]`;
            if (typeSel) typeSel.name = `outputs[${idx}][output_type]`;
            if (qtyInp) qtyInp.name = `outputs[${idx}][quantity]`;
            if (rmBtn) rmBtn.disabled = rows.length <= 1;
        });
    }

    function bindOutputRow(row) {
        row.querySelector('.output-type-select')?.addEventListener('change', recalcAll);
        row.querySelector('.output-qty-input')?.addEventListener('input', recalcAll);
        row.querySelector('.remove-output-row')?.addEventListener('click', function () {
            const rows = outputsBody.querySelectorAll('.output-row');
            if (rows.length <= 1) return;
            row.remove();
            reindexOutputRows();
            recalcAll();
        });
    }

    if (outputsBody) {
        outputsBody.querySelectorAll('.output-row').forEach(bindOutputRow);
        reindexOutputRows();
    }

    addOutputRowBtn?.addEventListener('click', function () {
        const firstRow = outputsBody.querySelector('.output-row');
        if (!firstRow) return;
        const clone = firstRow.cloneNode(true);
        const prodSel = clone.querySelector('.output-product-select');
        const typeSel = clone.querySelector('.output-type-select');
        const qtyInp = clone.querySelector('.output-qty-input');
        if (prodSel) prodSel.value = '';
        if (typeSel) typeSel.value = 'cleaned';
        if (qtyInp) qtyInp.value = '';
        outputsBody.appendChild(clone);
        bindOutputRow(clone);
        reindexOutputRows();
        recalcAll();
    });

    function recalcAll() {
        const inp = parseFloat(inputQty.value || '0') || 0;
        let cln = 0;
        let byp = 0;
        const rows = outputsBody ? outputsBody.querySelectorAll('.output-row') : [];
        rows.forEach(row => {
            const type = row.querySelector('.output-type-select')?.value || 'cleaned';
            const qty = parseFloat(row.querySelector('.output-qty-input')?.value || '0') || 0;
            if (type === 'byproduct') {
                byp += qty;
            } else {
                cln += qty;
            }
        });
        if (cleanedQty) cleanedQty.value = cln.toFixed(3);
        if (byproductQty) byproductQty.value = byp.toFixed(3);
        const totalOut = cln + byp;
        if (totalOutputDisplay) totalOutputDisplay.textContent = totalOut.toFixed(3);
        const diff = inp - totalOut;

        if (diff < -0.0001) {
            wastageDisplay.textContent = 'Invalid';
            warning.hidden = false;
        } else {
            wastageDisplay.textContent = Math.max(0, diff).toFixed(3);
            warning.hidden = true;
        }

        const millingOn = hasMilling.checked;
        millingWrap.hidden = !millingOn;
        if (millingOn && (parseFloat(milledInputQty.value || '0') || 0) === 0 && cln > 0) {
            milledInputQty.value = cln.toFixed(3);
        }
        const mInp = parseFloat(milledInputQty.value || '0') || 0;
        const dOut = parseFloat(dalQty.value || '0') || 0;
        const dByp = parseFloat(dalByproductQty.value || '0') || 0;
        millingWastageDisplay.textContent = Math.max(0, mInp - dOut - dByp).toFixed(3);
        remainingCleanedDisplay.textContent = Math.max(0, cln - mInp).toFixed(3);

        const packable = millingOn ? dOut : cln;
        packableQtyDisplay.textContent = packable.toFixed(3);
        const mode = document.querySelector('input[name="packing_mode"]:checked')?.value || 'loose';
        const isLoose = mode === 'loose';
        bagWeightField.hidden = isLoose;
        bagCountField.hidden = isLoose;

        if (isLoose) {
            bagCountInput.readOnly = false;
            packingBreakdownDisplay.textContent = packable.toFixed(3) + ' Loose';
        } else {
            const bw = parseFloat(bagWeightInput.value || '0') || 0;
            if (mode === 'bag') {
                bagCountInput.readOnly = true;
                bagCountInput.value = bw > 0 ? Math.floor((packable + 0.0001) / bw) : 0;
            } else {
                bagCountInput.readOnly = false;
            }
            const bc = parseInt(bagCountInput.value || '0', 10) || 0;
            const packed = bw * bc;
            const loose = Math.max(0, packable - packed);
            packingBreakdownDisplay.textContent = bc + ' Bags (' + packed.toFixed(3) + ') + ' + loose.toFixed(3) + ' Loose';
        }
    }

    sourceHidden.addEventListener('change', updateAvailable);
    [inputQty, cleanedQty, byproductQty, milledInputQty, dalQty, dalByproductQty, bagWeightInput, bagCountInput].forEach(el => {
        el.addEventListener('input', recalcAll);
    });
    hasMilling.addEventListener('change', recalcAll);
    packingRadios.forEach(r => r.addEventListener('change', recalcAll));

    updateAvailable();
    showStep(1);

    // 4. Help Modal
    const helpModal = document.getElementById('cleaningHelpModal');
    const helpBtn = document.getElementById('cleaningHelpBtn');
    const helpClose = document.getElementById('cleaningHelpClose');

    function openHelp() { helpModal.hidden = false; helpModal.style.display = 'flex'; }
    function closeHelp() { helpModal.hidden = true; helpModal.style.display = 'none'; }

    helpBtn?.addEventListener('click', openHelp);
    helpClose?.addEventListener('click', closeHelp);
    helpModal?.addEventListener('click', function (e) { if (e.target === helpModal) closeHelp(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && helpModal && !helpModal.hidden) closeHelp(); });
});
</script>
@endpush
