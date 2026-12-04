/* TradeAxis — Sales / Purchase returns. Vanilla JS only. */
(function () {
    'use strict';

    var form = document.querySelector('.js-return-form');
    if (!form) {
        initCancelModal();
        return;
    }

    var idField = form.dataset.idField || 'sale_item_id';
    var invoiceUrl = form.dataset.invoiceUrl || '';
    var invoiceSelect = form.querySelector('.js-invoice-select');
    var results = form.querySelector('#returnProductResults');
    var search = form.querySelector('#returnProductSearch');
    var addButton = form.querySelector('#addReturnProduct');
    var rows = form.querySelector('#returnItemRows');
    var template = form.querySelector('#returnLineTemplate');
    var partyPanel = form.querySelector('#returnParty');
    var totalsPanel = form.querySelector('#returnInvoiceTotals');
    var qtyTotal = form.querySelector('#returnQtyTotal');
    var amountTotal = form.querySelector('#returnAmountTotal');
    var settlement = form.querySelector('.js-settlement');
    var accountField = form.querySelector('.js-account-field');
    var accountSelect = form.querySelector('#account_id');
    var index = 100;

    function money(value) {
        return Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function qty(value) {
        return Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
    }

    function recalculate() {
        var totalQty = 0;
        var totalAmount = 0;

        Array.prototype.forEach.call(form.querySelectorAll('.js-return-line'), function (row) {
            var input = row.querySelector('.js-line-qty');
            var amount = row.querySelector('.js-line-amount');
            var value = Math.max(0, Number(input.value || 0));
            var max = Number(input.max || 0);

            if (value > max && max > 0) {
                value = max;
                input.value = value;
            }

            var lineAmount = value * Number(input.dataset.price || 0);
            amount.textContent = money(lineAmount);
            totalQty += value;
            totalAmount += lineAmount;
        });

        qtyTotal.textContent = qty(totalQty);
        amountTotal.textContent = money(totalAmount);
    }

    function optionFor(data) {
        var option = document.createElement('option');
        option.value = data.id;
        option.dataset.name = data.name || '';
        option.dataset.sku = data.sku || '';
        option.dataset.unit = data.unit || '';
        option.dataset.available = data.available || 0;
        option.dataset.price = data.price || 0;
        option.textContent = (data.name || 'Product') + ' (' + (data.sku || '—') + ') — ' + qty(data.available) + ' available';
        return option;
    }

    function fillResults(lines) {
        if (!results) return;
        results.innerHTML = '';
        lines.forEach(function (line) {
            results.appendChild(optionFor({
                id: line[idField],
                name: line.product_name,
                sku: line.sku,
                unit: line.unit,
                available: line.available,
                price: line.unit_price
            }));
        });
        filterResults();
    }

    function filterResults() {
        if (!results || !search) return;
        var term = (search.value || '').toLowerCase().trim();
        Array.prototype.forEach.call(results.options, function (option) {
            option.hidden = term !== '' && option.textContent.toLowerCase().indexOf(term) === -1;
        });
    }

    function loadInvoice(id) {
        if (!id || !invoiceUrl) return;
        var url = invoiceUrl.replace('__ID__', encodeURIComponent(id));

        fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok) throw new Error('Unable to load invoice');
                return response.json();
            })
            .then(function (data) {
                if (partyPanel) {
                    partyPanel.innerHTML = '<span class="record-name"></span><span class="record-subtitle"></span>';
                    partyPanel.querySelector('.record-name').textContent = data.party.name || '—';
                    partyPanel.querySelector('.record-subtitle').textContent = [data.party.code, data.invoice_number, data.payment_status].filter(Boolean).join(' · ');
                }
                if (totalsPanel) {
                    totalsPanel.innerHTML = '<p><span>Invoice total</span><strong>' + money(data.grand_total) + '</strong></p>' +
                        '<p><span>Outstanding</span><strong>' + money(data.due_amount) + '</strong></p>';
                }
                rows.innerHTML = '';
                fillResults(data.lines || []);
                recalculate();
            })
            .catch(function () {
                if (partyPanel) partyPanel.textContent = 'Could not load this invoice. Please refresh and try again.';
            });
    }

    function addLine() {
        if (!results || !results.value) return;
        var option = results.options[results.selectedIndex];
        if (!option || option.hidden) return;

        var used = Array.prototype.some.call(form.querySelectorAll('.js-return-line'), function (row) {
            return String(row.dataset.id) === String(option.value);
        });
        if (used) return;

        var html = template.innerHTML
            .split('__INDEX__').join(String(index++))
            .split('__ID__').join(option.value)
            .split('__NAME__').join(option.dataset.name || '')
            .split('__SKU__').join(option.dataset.sku || '');
        var wrapper = document.createElement('tbody');
        wrapper.innerHTML = html;
        var row = wrapper.firstElementChild;
        row.dataset.name = option.dataset.name || '';
        row.dataset.sku = option.dataset.sku || '';
        row.dataset.unit = option.dataset.unit || '';
        row.dataset.available = option.dataset.available || '0';
        row.dataset.price = option.dataset.price || '0';

        var quantity = row.querySelector('.js-line-qty');
        quantity.max = option.dataset.available || '0';
        quantity.dataset.price = option.dataset.price || '0';
        quantity.setAttribute('aria-label', 'Return quantity for ' + (option.dataset.name || 'product'));
        row.querySelector('.record-name').textContent = option.dataset.name || 'Product';
        row.querySelector('.record-subtitle').textContent = option.dataset.sku || '';
        rows.appendChild(row);
        recalculate();
    }

    if (invoiceSelect) {
        invoiceSelect.addEventListener('change', function () { loadInvoice(invoiceSelect.value); });
    }
    if (search) search.addEventListener('input', filterResults);
    if (addButton) addButton.addEventListener('click', addLine);

    form.addEventListener('click', function (event) {
        var remove = event.target.closest('.js-remove-line');
        if (!remove) return;
        var row = remove.closest('.js-return-line');
        if (row) row.remove();
        recalculate();
    });

    form.addEventListener('input', function (event) {
        if (event.target.classList.contains('js-line-qty')) recalculate();
    });

    function syncSettlement() {
        var value = settlement ? settlement.value : '';
        var isRefund = value === 'cash_refund' || value === 'bank_refund';
        if (accountField) accountField.style.display = isRefund ? '' : 'none';
        if (!accountSelect) return;
        accountSelect.required = isRefund;
        var expectedType = value === 'bank_refund' ? 'bank' : 'cash';
        Array.prototype.forEach.call(accountSelect.options, function (option) {
            if (!option.value) return;
            option.hidden = isRefund && option.dataset.type !== expectedType;
        });
        if (!isRefund) accountSelect.value = '';
    }

    if (settlement) {
        settlement.addEventListener('change', syncSettlement);
        syncSettlement();
    }

    // Build the picker from server-rendered rows (edit mode), if any.
    if (rows && rows.children.length) {
        fillResults(Array.prototype.map.call(rows.children, function (row) {
            return {
                id: row.dataset.id,
                product_name: row.dataset.name,
                sku: row.dataset.sku,
                unit: row.dataset.unit,
                quantity: row.dataset.available,
                unit_price: row.dataset.price
            };
        }));
    }
    recalculate();
    initCancelModal();

    function initCancelModal() {
        var modal = document.querySelector('.js-cancel-modal');
        if (!modal) return;
        var pendingForm = null;
        var message = modal.querySelector('#cancelReturnMessage');

        document.addEventListener('click', function (event) {
            var trigger = event.target.closest('.js-cancel-return');
            if (!trigger) return;
            pendingForm = document.getElementById(trigger.dataset.form);
            if (message) message.textContent = 'Cancel ' + (trigger.dataset.number || 'this return') + '? This reverses stock, party balances and journal entries.';
            modal.hidden = false;
        });

        modal.addEventListener('click', function (event) {
            if (event.target.closest('.js-cancel-modal-close') || event.target === modal) {
                modal.hidden = true;
                pendingForm = null;
            }
            if (event.target.closest('.js-cancel-modal-confirm') && pendingForm) {
                pendingForm.submit();
            }
        });
    }
})();
