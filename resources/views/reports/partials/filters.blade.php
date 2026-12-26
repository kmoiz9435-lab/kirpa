{{-- Shared report filters: period presets + custom range + search + relevant filters --}}
<form class="report-filters" method="GET" action="{{ url()->current() }}" id="reportFilterForm" aria-label="Report filters">
    <div class="report-filters-row">
        <div class="field field-period">
            <label class="field-label" for="period">Period</label>
            <select name="period" id="period" class="field-input" data-auto-submit>
                @php
                    $periods = [
                        'today' => 'Today',
                        'yesterday' => 'Yesterday',
                        'this_week' => 'This Week',
                        'this_month' => 'This Month',
                        'last_month' => 'Last Month',
                        'this_year' => 'This Year',
                        'custom' => 'Custom Date Range',
                    ];
                @endphp
                @foreach ($periods as $value => $label)
                    <option value="{{ $value }}" @selected(($period ?? 'this_month') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div class="field field-date" data-custom-dates @if (($period ?? '') !== 'custom') hidden @endif>
            <label class="field-label" for="from">Start Date</label>
            <input type="date" name="from" id="from" class="field-input" value="{{ old('from', $filters['from'] ?? $from ?? '') }}">
        </div>

        <div class="field field-date" data-custom-dates @if (($period ?? '') !== 'custom') hidden @endif>
            <label class="field-label" for="to">End Date</label>
            <input type="date" name="to" id="to" class="field-input" value="{{ old('to', $filters['to'] ?? $to ?? '') }}">
        </div>

        {{-- Always include resolved range for non-custom so search keeps dates --}}
        @if (($period ?? 'this_month') !== 'custom')
            <input type="hidden" name="from" value="{{ $filters['from'] ?? $from ?? '' }}">
            <input type="hidden" name="to" value="{{ $filters['to'] ?? $to ?? '' }}">
        @endif

        <div class="field field-search">
            <label class="field-label" for="search">Search</label>
            <input type="search" name="search" id="search" class="field-input" placeholder="Invoice, party, product…" value="{{ old('search', $filters['search'] ?? '') }}">
        </div>

        @if (request()->route('report') === 'party-outstanding')
            <div class="field field-balance-type">
                <label class="field-label" for="balance_type">Type</label>
                <select name="balance_type" id="balance_type" class="field-input" data-auto-submit>
                    <option value="">All</option>
                    <option value="receivable" @selected(($filters['balance_type'] ?? request('balance_type')) === 'receivable')>Receivable</option>
                    <option value="payable" @selected(($filters['balance_type'] ?? request('balance_type')) === 'payable')>Payable</option>
                </select>
            </div>
        @endif

        @if ($showParty ?? in_array($group ?? '', ['Sales', 'Purchases', 'Party', 'Cash'], true))
            @php
                $partyOptions = $partyOptions ?? (in_array($group ?? '', ['Sales'], true) ? ($customers ?? []) : (in_array($group ?? '', ['Purchases'], true) ? ($suppliers ?? []) : ($parties ?? [])));
                $selectedPartyId = (string) ($filters['party_id'] ?? '');
                $selectedPartyObj = $selectedPartyId !== '' ? collect($partyOptions)->first(fn ($p) => (string) $p->id === $selectedPartyId) : null;
                $selectedPartyLabel = $selectedPartyObj
                    ? ($selectedPartyObj->party_name . ($selectedPartyObj->party_code ? ' (' . $selectedPartyObj->party_code . ')' : ''))
                    : '';
            @endphp
            <div class="field field-party">
                <label class="field-label" for="partyFilterSearch">Party</label>
                <div class="report-combo" data-report-party-combo>
                    <input type="hidden" name="party_id" id="party_id" class="js-rp-value" value="{{ $selectedPartyId }}">
                    <div class="report-combo-wrap">
                        <input type="search"
                               id="partyFilterSearch"
                               class="field-input report-combo-input js-rp-search"
                               value="{{ $selectedPartyLabel }}"
                               placeholder="Search party (All parties)..."
                               autocomplete="off">
                        <button type="button" class="report-combo-btn js-rp-toggle" aria-label="Search parties" title="Search parties">
                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="11" cy="11" r="8" />
                                <line x1="21" y1="21" x2="16.65" y2="16.65" />
                            </svg>
                        </button>
                    </div>
                    <div class="report-combo-list js-rp-list" hidden role="listbox">
                        <button type="button" class="report-combo-opt js-rp-opt {{ $selectedPartyId === '' ? 'is-selected' : '' }}" data-id="" data-label="" data-search="all parties">All parties</button>
                        @foreach ($partyOptions as $opt)
                            @php $optLabel = $opt->party_name . ($opt->party_code ? ' (' . $opt->party_code . ')' : ''); @endphp
                            <button type="button"
                                    class="report-combo-opt js-rp-opt {{ $selectedPartyId === (string) $opt->id ? 'is-selected' : '' }}"
                                    data-id="{{ $opt->id }}"
                                    data-label="{{ $optLabel }}"
                                    data-search="{{ strtolower($optLabel) }}">{{ $optLabel }}</button>
                        @endforeach
                        <div class="report-combo-empty js-rp-empty" hidden>No matching party found.</div>
                    </div>
                </div>
            </div>
        @endif

        @if (($group ?? '') === 'Brokers')
            <div class="field">
                <label class="field-label" for="broker_id">Broker</label>
                <select name="broker_id" id="broker_id" class="field-input">
                    <option value="">All brokers</option>
                    @foreach (($brokers ?? []) as $brk)
                        <option value="{{ $brk->id }}" @selected((string) ($filters['broker_id'] ?? '') === (string) $brk->id)>{{ $brk->broker_name }} ({{ $brk->broker_code }})</option>
                    @endforeach
                </select>
            </div>
        @endif

        @if (in_array($report ?? '', ['sales-product-wise', 'sales-category-wise', 'purchases-product-wise', 'purchases-category-wise', 'stock-current', 'stock-valuation', 'stock-low', 'stock-out-of-stock', 'stock-category-wise', 'stock-in', 'stock-out', 'stock-movements'], true))
            <div class="field">
                <label class="field-label" for="category_id">Category</label>
                <select name="category_id" id="category_id" class="field-input">
                    <option value="">All categories</option>
                    @foreach (($categories ?? []) as $cat)
                        <option value="{{ $cat->id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $cat->id)>{{ $cat->category_name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        @if (in_array($report ?? '', ['sales-product-wise', 'purchases-product-wise', 'stock-movements', 'stock-in', 'stock-out'], true))
            <div class="field">
                <label class="field-label" for="product_id">Product</label>
                <select name="product_id" id="product_id" class="field-input">
                    <option value="">All products</option>
                    @foreach (($products ?? []) as $prod)
                        <option value="{{ $prod->id }}" @selected((string) ($filters['product_id'] ?? '') === (string) $prod->id)>{{ $prod->product_name }} ({{ $prod->sku }})</option>
                    @endforeach
                </select>
            </div>
        @endif

        @if (in_array($group ?? '', ['Sales'], true) && in_array($report ?? '', ['sales-invoice', 'sales-payment-status', 'sales-date-wise', 'sales-daily', 'sales-monthly', 'sales-customer-wise'], true))
            <div class="field">
                <label class="field-label" for="payment_status">Payment Status</label>
                <select name="payment_status" id="payment_status" class="field-input">
                    <option value="">All statuses</option>
                    <option value="paid" @selected(($filters['payment_status'] ?? '') === 'paid')>Paid</option>
                    <option value="partial" @selected(($filters['payment_status'] ?? '') === 'partial')>Partial</option>
                    <option value="unpaid" @selected(($filters['payment_status'] ?? '') === 'unpaid')>Unpaid</option>
                </select>
            </div>
        @endif

        @if (in_array($report ?? '', ['purchases-invoice', 'purchases-payment-status', 'purchases-date-wise', 'purchases-daily', 'purchases-monthly'], true))
            <div class="field">
                <label class="field-label" for="payment_status">Payment Status</label>
                <select name="payment_status" id="payment_status" class="field-input">
                    <option value="">All statuses</option>
                    <option value="paid" @selected(($filters['payment_status'] ?? '') === 'paid')>Paid</option>
                    <option value="partial" @selected(($filters['payment_status'] ?? '') === 'partial')>Partial</option>
                    <option value="unpaid" @selected(($filters['payment_status'] ?? '') === 'unpaid')>Unpaid</option>
                </select>
            </div>
        @endif

        @if (in_array($report ?? '', ['payments-received', 'payments-paid', 'broker-payments'], true))
            <div class="field">
                <label class="field-label" for="method">Method</label>
                <select name="method" id="method" class="field-input">
                    <option value="">All methods</option>
                    @foreach (($paymentMethods ?? []) as $m)
                        <option value="{{ $m }}" @selected(($filters['method'] ?? '') === $m)>{{ ucfirst(str_replace('_', ' ', $m)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label class="field-label" for="account_id">Account</label>
                <select name="account_id" id="account_id" class="field-input">
                    <option value="">All accounts</option>
                    @foreach (($accounts ?? []) as $acc)
                        <option value="{{ $acc->id }}" @selected((string) ($filters['account_id'] ?? '') === (string) $acc->id)>{{ $acc->account_name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        @if (($report ?? '') === 'broker-commissions')
            <div class="field">
                <label class="field-label" for="payment_status">Payment Status</label>
                <select name="payment_status" id="payment_status" class="field-input">
                    <option value="">All statuses</option>
                    <option value="paid" @selected(($filters['payment_status'] ?? '') === 'paid')>Paid</option>
                    <option value="partial" @selected(($filters['payment_status'] ?? '') === 'partial')>Partial</option>
                    <option value="unpaid" @selected(($filters['payment_status'] ?? '') === 'unpaid')>Unpaid</option>
                </select>
            </div>
        @endif

        <div class="field field-actions">
            <button type="submit" class="btn btn-primary">Apply</button>
            <a href="{{ url()->current() }}" class="btn btn-outline">Reset</a>
        </div>
    </div>

    <p class="report-range-note">
        Showing <strong>{{ $range['label'] ?? '…' }}</strong>
        @if (! empty($filters['from']) || ! empty($filters['to']))
            ({{ $filters['from'] ?? '…' }} → {{ $filters['to'] ?? '…' }})
        @endif
    </p>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-report-party-combo]').forEach(function (combo) {
        const valInput = combo.querySelector('.js-rp-value');
        const searchInput = combo.querySelector('.js-rp-search');
        const toggleBtn = combo.querySelector('.js-rp-toggle');
        const list = combo.querySelector('.js-rp-list');
        const opts = Array.from(combo.querySelectorAll('.js-rp-opt'));
        const emptyMsg = combo.querySelector('.js-rp-empty');
        let activeIdx = -1;

        function visibleOpts() { return opts.filter(o => !o.hidden); }

        function highlight(idx) {
            const vis = visibleOpts();
            opts.forEach(o => o.classList.remove('is-active'));
            if (!vis.length) { activeIdx = -1; return; }
            activeIdx = Math.max(0, Math.min(vis.length - 1, idx));
            vis[activeIdx].classList.add('is-active');
            vis[activeIdx].scrollIntoView({ block: 'nearest' });
        }

        function filter(q) {
            const term = (q || '').trim().toLowerCase();
            let count = 0;
            opts.forEach(o => {
                const match = !term || (o.dataset.search || '').includes(term);
                o.hidden = !match;
                if (match) count++;
            });
            if (emptyMsg) emptyMsg.hidden = count > 0;
            highlight(0);
        }

        function selectOpt(opt) {
            opts.forEach(o => o.classList.remove('is-selected', 'is-active'));
            opt.classList.add('is-selected');
            valInput.value = opt.dataset.id || '';
            searchInput.value = opt.dataset.label || '';
            list.hidden = true;
        }

        searchInput.addEventListener('focus', function () { filter(''); list.hidden = false; });
        searchInput.addEventListener('input', function () {
            list.hidden = false;
            filter(searchInput.value);
            if (!searchInput.value.trim()) valInput.value = '';
        });
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (list.hidden) { filter(''); list.hidden = false; } else { highlight(activeIdx + 1); }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (!list.hidden) highlight(activeIdx - 1);
            } else if (e.key === 'Enter' && !list.hidden) {
                const vis = visibleOpts();
                if (activeIdx >= 0 && vis[activeIdx]) {
                    e.preventDefault();
                    selectOpt(vis[activeIdx]);
                }
            } else if (e.key === 'Escape' && !list.hidden) {
                list.hidden = true;
            }
        });
        toggleBtn.addEventListener('click', function () {
            if (list.hidden) { filter(''); list.hidden = false; searchInput.focus(); } else { list.hidden = true; }
        });
        opts.forEach(o => o.addEventListener('click', () => selectOpt(o)));
        document.addEventListener('click', function (e) { if (!combo.contains(e.target)) list.hidden = true; });
    });
});
</script>
