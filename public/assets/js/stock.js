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

    var form = document.querySelector('.js-adjustment-form');

    if (form) {
        form.addEventListener('submit', function (event) {
            var product = document.querySelector('.js-adjust-product');
            var qtyInput = document.querySelector('.js-adjust-quantity');
            var warning = document.querySelector('.js-adjust-warning');

            if (product && product.value && qtyInput && warning && ! warning.hidden) {
                event.preventDefault();
                notify('Adjustment cannot make stock negative.', 'error');
                return;
            }

            var button = form.querySelector('.js-submit-btn');
            if (button && ! button.disabled) {
                button.disabled = true;
                button.classList.add('is-loading');
                button.innerHTML = '<span class="spinner" aria-hidden="true"></span> Saving…';
            }
        });
    }

    var productSelect = document.querySelector('.js-adjust-product');
    var warehouseSelect = document.querySelector('.js-adjust-warehouse');
    var typeSelect = document.querySelector('.js-adjust-type');
    var quantityInput = document.querySelector('.js-adjust-quantity');
    var currentEl = document.querySelector('.js-current-quantity');
    var newEl = document.querySelector('.js-new-quantity');
    var warningEl = document.querySelector('.js-adjust-warning');

    function recalculate() {
        if (! productSelect || ! currentEl || ! newEl || ! warningEl) {
            return;
        }

        var selected = productSelect.options[productSelect.selectedIndex];
        var current = selected && selected.dataset.quantity ? Number(selected.dataset.quantity) : 0;
        if (warehouseSelect && warehouseSelect.value && selected && selected.dataset.warehouses) {
            try {
                var whMap = JSON.parse(selected.dataset.warehouses);
                current = whMap[warehouseSelect.value] !== undefined ? Number(whMap[warehouseSelect.value]) : 0;
            } catch (e) {}
        }
        var amount = Number(quantityInput && quantityInput.value ? quantityInput.value : 0);
        var isIncrease = ! typeSelect || typeSelect.value === 'increase';
        var next = isIncrease ? current + amount : current - amount;

        currentEl.textContent = selected ? current.toFixed(3) : '—';
        newEl.textContent = selected ? Math.max(0, next).toFixed(3) : '—';

        var invalid = selected && ! isIncrease && next < -0.0001;
        warningEl.hidden = ! invalid;
        newEl.style.color = invalid ? '#b91c1c' : '';
    }

    if (productSelect) productSelect.addEventListener('change', recalculate);
    if (typeSelect) typeSelect.addEventListener('change', recalculate);
    if (warehouseSelect) warehouseSelect.addEventListener('change', recalculate);
    if (quantityInput) quantityInput.addEventListener('input', recalculate);
    recalculate();

    var filterForm = document.getElementById('stockFilters');

    if (filterForm) {
        filterForm.querySelectorAll('.js-auto-submit').forEach(function (select) {
            select.addEventListener('change', function () {
                filterForm.submit();
            });
        });
    }
})();
