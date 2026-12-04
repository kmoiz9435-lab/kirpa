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

    /* ----------------------------------------------------------------------
       Flash messages and submit loading state
       ---------------------------------------------------------------------- */
    document.querySelectorAll('.js-flash-toast').forEach(function (element) {
        var message = element.getAttribute('data-message');
        if (message) {
            notify(message, element.getAttribute('data-type'));
        }
    });

    var form = document.querySelector('.js-purchase-form');

    if (form) {
        form.addEventListener('submit', function () {
            var button = form.querySelector('.js-submit-btn');
            if (!button || button.disabled) {
                return;
            }
            button.disabled = true;
            button.classList.add('is-loading');
            button.innerHTML = '<span class="spinner" aria-hidden="true"></span> Saving…';
        });
    }

    /* ----------------------------------------------------------------------
       Purchase item rows + calculations
       ---------------------------------------------------------------------- */
    var tbody = document.getElementById('itemRows');
    var template = document.getElementById('itemRowTemplate');

    if (tbody && template) {
        var catalog = document.getElementById('productCatalog');
        var search = document.getElementById('productSearch');
        var results = document.getElementById('productResults');
        var addButton = document.getElementById('addProductBtn');

        function rows() {
            return Array.from(tbody.querySelectorAll('.js-item-row'));
        }

        function reindex() {
            rows().forEach(function (row, index) {
                row.dataset.index = String(index);
                row.querySelectorAll('[name]').forEach(function (field) {
                    field.name = field.name.replace(/items\[[^\]]+\]/, 'items[' + index + ']');
                });
            });
        }

        function optionFor(productId) {
            return catalog ? Array.from(catalog.options).find(function (option) {
                return option.value === String(productId);
            }) : null;
        }

        function syncRow(row) {
            var select = row.querySelector('.js-product-select');
            var option = select && select.value ? optionFor(select.value) : null;
            var unitCell = row.querySelector('.js-item-unit');
            var priceInput = row.querySelector('.js-price');

            if (unitCell) {
                unitCell.textContent = option ? (option.dataset.unit || '') : '';
            }
            if (option && priceInput && (!priceInput.value || Number(priceInput.value) === 0)) {
                priceInput.value = option.dataset.price || 0;
            }
        }

        function recalculate() {
            var subtotal = 0;

            rows().forEach(function (row) {
                var quantity = Number(row.querySelector('.js-qty').value || 0);
                var price = Number(row.querySelector('.js-price').value || 0);
                var discount = Number(row.querySelector('.js-discount').value || 0);
                var total = Math.max(0, Math.round((quantity * price - discount) * 100) / 100);

                row.querySelector('.js-line-total').textContent = money(total);
                subtotal = Math.round((subtotal + total) * 100) / 100;
            });

            var discountType = document.getElementById('discount_type');
            var discountValue = document.getElementById('discount_value');
            var paidInput = document.getElementById('paid_amount');
            var type = discountType ? discountType.value : 'fixed';
            var value = Number(discountValue ? discountValue.value : 0);
            var discountAmount = type === 'percent'
                ? Math.round(subtotal * value / 100 * 100) / 100
                : Math.min(value, subtotal);
            var grandTotal = Math.max(0, Math.round((subtotal - discountAmount) * 100) / 100);
            var paid = Number(paidInput ? paidInput.value : 0);
            var due = Math.max(0, Math.round((grandTotal - paid) * 100) / 100);

            var subtotalEl = document.getElementById('summarySubtotal');
            var discountEl = document.getElementById('summaryDiscount');
            var grandEl = document.getElementById('summaryGrandTotal');
            var dueEl = document.getElementById('summaryDue');
            var statusEl = document.getElementById('summaryPaymentStatus');

            if (subtotalEl) subtotalEl.textContent = money(subtotal);
            if (discountEl) discountEl.textContent = money(discountAmount);
            if (grandEl) grandEl.textContent = money(grandTotal);
            if (dueEl) dueEl.textContent = money(due);

            if (statusEl) {
                var status = due <= 0 ? 'paid' : (paid > 0 ? 'partial' : 'unpaid');
                statusEl.textContent = status.charAt(0).toUpperCase() + status.slice(1);
                statusEl.className = 'pay-badge pay-badge--' + status;
            }

            if (paidInput) {
                paidInput.max = money(grandTotal);
            }
        }

        function addRow(productId) {
            var holder = document.createElement('tbody');
            holder.innerHTML = template.innerHTML.trim();
            var row = holder.firstElementChild;
            if (!row) {
                return;
            }
            tbody.appendChild(row);
            reindex();

            if (productId) {
                var select = row.querySelector('.js-product-select');
                select.value = productId;
                syncRow(row);
            }
            recalculate();
        }

        function renderResults() {
            if (!results || !catalog) {
                return;
            }
            var query = (search ? search.value : '').toLowerCase().trim();
            results.innerHTML = '';
            Array.from(catalog.options).filter(function (option) {
                return (option.dataset.label || option.textContent).toLowerCase().indexOf(query) !== -1;
            }).slice(0, 50).forEach(function (option) {
                var item = document.createElement('option');
                item.value = option.value;
                item.textContent = option.dataset.label || option.textContent;
                results.appendChild(item);
            });
        }

        if (search) {
            search.addEventListener('input', renderResults);
            search.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' && results && results.options.length) {
                    event.preventDefault();
                    results.selectedIndex = 0;
                    addRow(results.value);
                }
            });
        }

        if (addButton) {
            addButton.addEventListener('click', function () {
                if (!results || !results.value) {
                    notify('Choose a product from the search results first.', 'error');
                    return;
                }
                addRow(results.value);
            });
        }

        if (results) {
            results.addEventListener('dblclick', function () {
                if (results.value) {
                    addRow(results.value);
                }
            });
        }

        tbody.addEventListener('change', function (event) {
            var row = event.target.closest('.js-item-row');
            if (!row) return;
            if (event.target.classList.contains('js-product-select')) {
                syncRow(row);
            }
            recalculate();
        });

        tbody.addEventListener('input', function (event) {
            if (event.target.closest('.js-item-row')) {
                recalculate();
            }
        });

        tbody.addEventListener('click', function (event) {
            var button = event.target.closest('.js-remove-item');
            if (!button) return;
            var row = button.closest('.js-item-row');
            var current = rows();

            if (current.length === 1) {
                var select = row.querySelector('.js-product-select');
                select.value = '';
                row.querySelector('.js-qty').value = 1;
                row.querySelector('.js-price').value = 0;
                row.querySelector('.js-discount').value = 0;
                syncRow(row);
            } else {
                row.remove();
                reindex();
            }
            recalculate();
        });

        ['discount_type', 'discount_value', 'paid_amount'].forEach(function (id) {
            var element = document.getElementById(id);
            if (element) {
                element.addEventListener('input', recalculate);
                element.addEventListener('change', recalculate);
            }
        });

        renderResults();
        rows().forEach(syncRow);
        recalculate();
    }

    /* ----------------------------------------------------------------------
       Cancel purchase confirmation
       ---------------------------------------------------------------------- */
    var modal = document.querySelector('.js-cancel-modal');

    if (modal) {
        var invoiceTarget = modal.querySelector('.js-cancel-invoice');
        var confirmButton = modal.querySelector('.js-cancel-confirm');
        var dismissButton = modal.querySelector('.js-cancel-dismiss');
        var pendingForm = null;
        var lastTrigger = null;

        function open(button) {
            pendingForm = document.getElementById(button.getAttribute('data-form'));
            lastTrigger = button;
            if (invoiceTarget) {
                invoiceTarget.textContent = button.getAttribute('data-invoice') || 'this invoice';
            }
            modal.hidden = false;
            document.body.classList.add('drawer-open');
            if (confirmButton) confirmButton.focus();
        }

        function close() {
            modal.hidden = true;
            pendingForm = null;
            document.body.classList.remove('drawer-open');
            if (lastTrigger) lastTrigger.focus();
        }

        document.querySelectorAll('.js-cancel-purchase').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                open(button);
            });
        });

        if (dismissButton) dismissButton.addEventListener('click', close);
        modal.addEventListener('click', function (event) {
            if (event.target === modal) close();
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !modal.hidden) close();
        });
        if (confirmButton) {
            confirmButton.addEventListener('click', function () {
                if (pendingForm) pendingForm.submit();
            });
        }
    }

    /* ----------------------------------------------------------------------
       Filters: submit when a dropdown selection changes
       ---------------------------------------------------------------------- */
    var filterForm = document.getElementById('purchaseFilters');

    if (filterForm) {
        filterForm.querySelectorAll('.js-auto-submit').forEach(function (select) {
            select.addEventListener('change', function () {
                filterForm.submit();
            });
        });
    }
})();
