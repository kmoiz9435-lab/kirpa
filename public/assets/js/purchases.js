(function () {
    'use strict';

    if (window.TradeAxisInvoiceSheet) {
        window.TradeAxisInvoiceSheet.initFlashToasts();
        window.TradeAxisInvoiceSheet.initForm({
            formSelector: '.js-purchase-form',
            emptyPartyText: 'No matching supplier found',
            missingPartyMessage: 'Select a supplier from the search list.',
            showStock: false
        });
        window.TradeAxisInvoiceSheet.initCancelModal('.js-cancel-purchase');
        window.TradeAxisInvoiceSheet.initAutoFilters('purchaseFilters');
        return;
    }

    // Fallback for index/show views where invoice-sheet.js is not loaded.
    document.querySelectorAll('.js-flash-toast').forEach(function (element) {
        var message = element.getAttribute('data-message');
        if (message && window.TradeAxisUI && typeof window.TradeAxisUI.showToast === 'function') {
            window.TradeAxisUI.showToast(message, element.getAttribute('data-type'));
        }
    });

    var modal = document.querySelector('.js-cancel-modal');
    if (modal) {
        var invoiceTarget = modal.querySelector('.js-cancel-invoice');
        var confirmButton = modal.querySelector('.js-cancel-confirm');
        var dismissButton = modal.querySelector('.js-cancel-dismiss');
        var pendingForm = null;
        var lastTrigger = null;

        function close() {
            modal.hidden = true;
            pendingForm = null;
            document.body.classList.remove('drawer-open');
            if (lastTrigger) lastTrigger.focus();
        }

        document.querySelectorAll('.js-cancel-purchase').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                pendingForm = document.getElementById(button.getAttribute('data-form'));
                lastTrigger = button;
                if (invoiceTarget) invoiceTarget.textContent = button.getAttribute('data-invoice') || 'this invoice';
                modal.hidden = false;
                document.body.classList.add('drawer-open');
                if (confirmButton) confirmButton.focus();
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

    var filterForm = document.getElementById('purchaseFilters');
    if (filterForm) {
        filterForm.querySelectorAll('.js-auto-submit').forEach(function (select) {
            select.addEventListener('change', function () {
                filterForm.submit();
            });
        });
    }
})();
