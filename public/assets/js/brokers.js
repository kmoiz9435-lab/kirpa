(function () {
    'use strict';

    function notify(message, type) {
        if (window.TradeAxisUI && typeof window.TradeAxisUI.showToast === 'function') {
            window.TradeAxisUI.showToast(message, type);
        }
    }

    function money(value) {
        return Number(value || 0).toFixed(2);
    }

    document.querySelectorAll('.js-flash-toast').forEach(function (element) {
        var message = element.getAttribute('data-message');
        if (message) {
            notify(message, element.getAttribute('data-type'));
        }
    });

    /* Loading state for standard broker forms */
    document.querySelectorAll('.js-broker-form, .js-commission-form, .js-broker-adjust-form').forEach(function (form) {
        form.addEventListener('submit', function () {
            var button = form.querySelector('.js-submit-btn');
            if (!button || button.disabled) return;
            button.disabled = true;
            button.classList.add('is-loading');
            button.innerHTML = '<span class="spinner" aria-hidden="true"></span> Saving…';
        });
    });

    /* Filter auto-submit */
    document.querySelectorAll('.js-filter-form').forEach(function (filterForm) {
        filterForm.querySelectorAll('.js-auto-submit').forEach(function (select) {
            select.addEventListener('change', function () {
                filterForm.submit();
            });
        });
    });

    /* Delete broker modal */
    var deleteModal = document.querySelector('.js-delete-modal');
    if (deleteModal) {
        var nameTarget = deleteModal.querySelector('.js-delete-name');
        var confirmBtn = deleteModal.querySelector('.js-confirm-delete');
        var cancelBtn = deleteModal.querySelector('.js-cancel-delete');
        var pendingForm = null;
        var lastTrigger = null;

        function openDelete(button) {
            pendingForm = document.getElementById(button.getAttribute('data-form'));
            lastTrigger = button;
            if (nameTarget) nameTarget.textContent = button.getAttribute('data-name') || 'this broker';
            deleteModal.hidden = false;
            if (confirmBtn) confirmBtn.focus();
        }

        function closeDelete() {
            deleteModal.hidden = true;
            pendingForm = null;
            if (lastTrigger) lastTrigger.focus();
        }

        document.querySelectorAll('.js-delete-record').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                openDelete(button);
            });
        });

        if (cancelBtn) cancelBtn.addEventListener('click', closeDelete);
        deleteModal.addEventListener('click', function (event) { if (event.target === deleteModal) closeDelete(); });
        document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !deleteModal.hidden) closeDelete(); });
        if (confirmBtn) confirmBtn.addEventListener('click', function () { if (pendingForm) pendingForm.submit(); });
    }

    /* Manual commission live calculator */
    var commForm = document.querySelector('.js-commission-form');
    if (commForm) {
        var cBroker = commForm.querySelector('#broker_id');
        var cDealAmount = commForm.querySelector('#deal_amount');
        var cDealQty = commForm.querySelector('#deal_quantity');
        var cType = commForm.querySelector('#commission_type');
        var cRate = commForm.querySelector('#commission_rate');
        var cPreview = document.getElementById('commissionPreview');

        function updateCommissionPreview() {
            if (!cPreview) return;
            var type = cType ? cType.value : 'percent';
            var rate = Number(cRate ? cRate.value : 0);
            var deal = Number(cDealAmount ? cDealAmount.value : 0);
            var qty = Number(cDealQty ? cDealQty.value : 0);
            var total = 0;

            if (type === 'percent') total = Math.round(deal * rate / 100 * 100) / 100;
            else if (type === 'fixed') total = Math.round(rate * 100) / 100;
            else if (type === 'per_unit') total = Math.round(qty * rate * 100) / 100;

            cPreview.textContent = money(total);
        }

        if (cBroker) {
            cBroker.addEventListener('change', function () {
                var opt = cBroker.options[cBroker.selectedIndex];
                if (opt && cBroker.value) {
                    if (cType && opt.dataset.commissionType) cType.value = opt.dataset.commissionType;
                    if (cRate && opt.dataset.commissionRate !== undefined) cRate.value = opt.dataset.commissionRate;
                }
                updateCommissionPreview();
            });
        }

        [cDealAmount, cDealQty, cType, cRate].forEach(function (el) {
            if (el) {
                el.addEventListener('input', updateCommissionPreview);
                el.addEventListener('change', updateCommissionPreview);
            }
        });

        updateCommissionPreview();
    }

    /* Broker payment allocation form */
    var payForm = document.querySelector('.js-broker-payment-form');
    if (payForm) {
        var brokerSelect = payForm.querySelector('.js-broker-select');
        var amountInput = payForm.querySelector('.js-amount');
        var openingRow = payForm.querySelector('.js-opening-row');
        var openingDueEl = document.getElementById('openingDueDisplay');
        var openingCheck = payForm.querySelector('.js-opening-check');
        var openingInput = payForm.querySelector('.js-opening-input');
        var commRows = Array.from(payForm.querySelectorAll('.js-allocation-row'));
        var payAmountEl = document.getElementById('payAmount');
        var allocatedEl = document.getElementById('allocatedTotal');
        var remainingEl = document.getElementById('remainingTotal');

        function currentAllocated() {
            var total = 0;
            if (openingCheck && openingCheck.checked && openingInput) {
                total += Number(openingInput.value || 0);
            }
            commRows.forEach(function (row) {
                var check = row.querySelector('.js-allocate-check');
                var input = row.querySelector('.js-allocation-input');
                if (check && check.checked && input) {
                    total += Number(input.value || 0);
                }
            });
            return Math.round(total * 100) / 100;
        }

        function recalculatePay() {
            var amount = Number(amountInput && amountInput.value ? amountInput.value : 0);
            var allocated = currentAllocated();

            if (payAmountEl) payAmountEl.textContent = money(amount);
            if (allocatedEl) allocatedEl.textContent = money(allocated);
            if (remainingEl) remainingEl.textContent = money(amount - allocated);
            if (amountInput) amountInput.classList.toggle('is-invalid', allocated > amount + 0.01);
        }

        function filterBrokerRows() {
            var selected = brokerSelect ? brokerSelect.value : '';
            var opt = brokerSelect ? brokerSelect.options[brokerSelect.selectedIndex] : null;
            var openingDue = opt && selected ? Number(opt.dataset.openingDue || 0) : 0;

            if (openingRow) {
                openingRow.hidden = !(selected !== '' && openingDue > 0);
                if (openingDueEl) {
                    openingDueEl.textContent = money(openingDue);
                    openingDueEl.dataset.outstanding = money(openingDue);
                }
                if (openingRow.hidden) {
                    if (openingCheck) openingCheck.checked = false;
                    if (openingInput) { openingInput.value = 0; openingInput.disabled = true; }
                }
            }

            commRows.forEach(function (row) {
                var visible = selected !== '' && row.dataset.brokerId === selected;
                row.hidden = !visible;
                if (!visible) {
                    var check = row.querySelector('.js-allocate-check');
                    var input = row.querySelector('.js-allocation-input');
                    if (check) check.checked = false;
                    if (input) { input.value = 0; input.disabled = true; }
                }
            });

            recalculatePay();
        }

        if (brokerSelect) brokerSelect.addEventListener('change', filterBrokerRows);
        if (amountInput) amountInput.addEventListener('input', recalculatePay);

        if (openingCheck && openingInput) {
            openingCheck.addEventListener('change', function () {
                openingInput.disabled = !openingCheck.checked;
                if (openingCheck.checked) {
                    var outstanding = Number(openingDueEl ? openingDueEl.dataset.outstanding : 0);
                    var amount = Number(amountInput && amountInput.value ? amountInput.value : 0);
                    var already = currentAllocated() - Number(openingInput.value || 0);
                    openingInput.value = money(Math.max(0, Math.min(outstanding, amount - already)));
                } else {
                    openingInput.value = 0;
                }
                recalculatePay();
            });
            openingInput.addEventListener('input', recalculatePay);
        }

        commRows.forEach(function (row) {
            var check = row.querySelector('.js-allocate-check');
            var input = row.querySelector('.js-allocation-input');
            var outstandingCell = row.querySelector('[data-outstanding]');

            if (check && input) {
                check.addEventListener('change', function () {
                    input.disabled = !check.checked;
                    if (check.checked) {
                        var outstanding = Number(outstandingCell ? outstandingCell.dataset.outstanding : 0);
                        var amount = Number(amountInput && amountInput.value ? amountInput.value : 0);
                        var already = currentAllocated() - Number(input.value || 0);
                        input.value = money(Math.max(0, Math.min(outstanding, amount - already)));
                    } else {
                        input.value = 0;
                    }
                    recalculatePay();
                });
                input.addEventListener('input', recalculatePay);
            }
        });

        payForm.addEventListener('submit', function (event) {
            var amount = Number(amountInput && amountInput.value ? amountInput.value : 0);
            var allocated = currentAllocated();

            if (Math.abs(allocated - amount) > 0.01 || allocated <= 0) {
                event.preventDefault();
                notify('Allocated amounts must equal the payment amount.', 'error');
                return;
            }

            var button = payForm.querySelector('.js-submit-btn');
            if (button && !button.disabled) {
                button.disabled = true;
                button.classList.add('is-loading');
                button.innerHTML = '<span class="spinner" aria-hidden="true"></span> Saving…';
            }
        });

        filterBrokerRows();
    }
})();
