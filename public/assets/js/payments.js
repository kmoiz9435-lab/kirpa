(function () {
    'use strict';

    function notify(message, type) {
        if (window.TradeAxisUI && typeof window.TradeAxisUI.showToast === 'function') {
            window.TradeAxisUI.showToast(message, type);
        }
    }

    document.querySelectorAll('.js-flash-toast').forEach(function (element) {
        var message = element.getAttribute('data-message');
        if (message) {
            notify(message, element.getAttribute('data-type'));
        }
    });

    /* Receipt / payment allocation form */
    var form = document.querySelector('.js-payment-form');

    if (form) {
        var partySelect = form.querySelector('.js-party-select');
        var amountInput = form.querySelector('.js-amount');
        var advanceToggle = form.querySelector('.js-advance-toggle');
        var allocationsCard = form.querySelector('.js-allocations-card');
        var rows = Array.from(form.querySelectorAll('.js-allocation-row'));
        var amountEl = document.getElementById('receiptAmount');
        var allocatedEl = document.getElementById('allocatedTotal');
        var remainingEl = document.getElementById('remainingTotal');

        function isAdvance() {
            return Boolean(advanceToggle && advanceToggle.checked);
        }

        function money(value) {
            return Number(value || 0).toFixed(2);
        }

        function recalculate() {
            var amount = Number(amountInput && amountInput.value ? amountInput.value : 0);
            var advance = isAdvance();
            if (allocationsCard) {
                allocationsCard.hidden = advance;
            }

            if (advance) {
                if (amountEl) amountEl.textContent = money(amount);
                if (allocatedEl) allocatedEl.textContent = money(amount) + ' (Advance)';
                if (remainingEl) remainingEl.textContent = '0.00';
                if (amountInput) amountInput.classList.remove('is-invalid');
                return;
            }

            var allocated = rows.reduce(function (total, row) {
                var check = row.querySelector('.js-allocate-check');
                var input = row.querySelector('.js-allocation-input');
                return total + (check && check.checked && input ? Number(input.value || 0) : 0);
            }, 0);
            allocated = Math.round(allocated * 100) / 100;

            if (amountEl) amountEl.textContent = money(amount);
            if (allocatedEl) allocatedEl.textContent = money(allocated);
            if (remainingEl) remainingEl.textContent = money(amount - allocated);
            if (amountInput) amountInput.classList.toggle('is-invalid', allocated > amount + 0.01);
        }

        function filterRows() {
            var selected = partySelect ? partySelect.value : '';
            rows.forEach(function (row) {
                var visible = selected !== '' && row.dataset.partyId === selected;
                row.hidden = !visible;
                if (!visible) {
                    var check = row.querySelector('.js-allocate-check');
                    var input = row.querySelector('.js-allocation-input');
                    if (check) check.checked = false;
                    if (input) { input.value = 0; input.disabled = true; }
                }
            });
            recalculate();
        }

        if (partySelect) partySelect.addEventListener('change', filterRows);
        if (amountInput) amountInput.addEventListener('input', recalculate);
        if (advanceToggle) {
            advanceToggle.addEventListener('change', function () {
                if (isAdvance()) {
                    rows.forEach(function (row) {
                        var check = row.querySelector('.js-allocate-check');
                        var input = row.querySelector('.js-allocation-input');
                        if (check) check.checked = false;
                        if (input) { input.value = 0; input.disabled = true; }
                    });
                }
                recalculate();
            });
        }

        rows.forEach(function (row) {
            var check = row.querySelector('.js-allocate-check');
            var input = row.querySelector('.js-allocation-input');

            if (check) {
                check.addEventListener('change', function () {
                    if (input) {
                        input.disabled = !check.checked;
                        if (check.checked) {
                            var outstanding = Number(row.querySelector('[data-outstanding]').dataset.outstanding || 0);
                            var amount = Number(amountInput && amountInput.value ? amountInput.value : 0);
                            input.value = money(Math.min(outstanding, amount));
                        } else {
                            input.value = 0;
                        }
                    }
                    recalculate();
                });
            }

            if (input) input.addEventListener('input', recalculate);
        });

        form.addEventListener('submit', function (event) {
            var amount = Number(amountInput && amountInput.value ? amountInput.value : 0);
            if (!isAdvance()) {
                var allocated = rows.reduce(function (total, row) {
                    var check = row.querySelector('.js-allocate-check');
                    var input = row.querySelector('.js-allocation-input');
                    return total + (check && check.checked && input ? Number(input.value || 0) : 0);
                }, 0);

                if (Math.abs(allocated - amount) > 0.01) {
                    event.preventDefault();
                    notify('Allocated amounts must equal the payment amount.', 'error');
                    return;
                }
            }

            var button = form.querySelector('.js-submit-btn');
            if (button && ! button.disabled) {
                button.disabled = true;
                button.classList.add('is-loading');
                button.innerHTML = '<span class="spinner" aria-hidden="true"></span> Saving…';
            }
        });

        filterRows();
    }

    /* Account form loading state */
    var accountForm = document.querySelector('.js-account-form');

    if (accountForm) {
        accountForm.addEventListener('submit', function () {
            var button = accountForm.querySelector('.js-submit-btn');
            if (button && ! button.disabled) {
                button.disabled = true;
                button.classList.add('is-loading');
                button.innerHTML = '<span class="spinner" aria-hidden="true"></span> Saving…';
            }
        });
    }

    /* Delete account confirmation */
    var modal = document.querySelector('.js-delete-modal');

    if (modal) {
        var nameTarget = modal.querySelector('.js-delete-name');
        var confirmButton = modal.querySelector('.js-confirm-delete');
        var cancelButton = modal.querySelector('.js-cancel-delete');
        var pendingForm = null;
        var lastTrigger = null;

        function open(button) {
            pendingForm = document.getElementById(button.getAttribute('data-form'));
            lastTrigger = button;
            if (nameTarget) nameTarget.textContent = button.getAttribute('data-name') || 'this account';
            modal.hidden = false;
            if (confirmButton) confirmButton.focus();
        }

        function close() {
            modal.hidden = true;
            pendingForm = null;
            if (lastTrigger) lastTrigger.focus();
        }

        document.querySelectorAll('.js-delete-account').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                open(button);
            });
        });

        if (cancelButton) cancelButton.addEventListener('click', close);
        modal.addEventListener('click', function (event) { if (event.target === modal) close(); });
        document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !modal.hidden) close(); });
        if (confirmButton) confirmButton.addEventListener('click', function () { if (pendingForm) pendingForm.submit(); });
    }

    /* Filters: submit when a dropdown changes */
    var filterForm = document.getElementById('paymentFilters');

    if (filterForm) {
        filterForm.querySelectorAll('.js-auto-submit').forEach(function (select) {
            select.addEventListener('change', function () { filterForm.submit(); });
        });
    }
})();
