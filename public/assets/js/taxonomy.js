(function () {
    'use strict';

    function notify(message, type) {
        if (window.TradeAxisUI && typeof window.TradeAxisUI.showToast === 'function') {
            window.TradeAxisUI.showToast(message, type);
        }
    }

    /* ----------------------------------------------------------------------
       Flash messages rendered by the controllers
       ---------------------------------------------------------------------- */
    document.querySelectorAll('.js-flash-toast').forEach(function (element) {
        var message = element.getAttribute('data-message');
        if (message) {
            notify(message, element.getAttribute('data-type'));
        }
    });

    /* ----------------------------------------------------------------------
       Submit loading state
       ---------------------------------------------------------------------- */
    var form = document.querySelector('.js-taxonomy-form');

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
       Delete confirmation modal
       ---------------------------------------------------------------------- */
    var modal = document.querySelector('.js-delete-modal');

    if (modal) {
        var nameTarget = modal.querySelector('.js-delete-name');
        var confirmButton = modal.querySelector('.js-confirm-delete');
        var cancelButton = modal.querySelector('.js-cancel-delete');
        var pendingForm = null;
        var lastTrigger = null;

        function openModal(button) {
            pendingForm = document.getElementById(button.getAttribute('data-form'));
            lastTrigger = button;
            if (nameTarget) {
                nameTarget.textContent = button.getAttribute('data-name') || 'this record';
            }
            modal.hidden = false;
            document.body.classList.add('drawer-open');
            if (confirmButton) {
                confirmButton.focus();
            }
        }

        function closeModal() {
            modal.hidden = true;
            pendingForm = null;
            document.body.classList.remove('drawer-open');
            if (lastTrigger) {
                lastTrigger.focus();
            }
        }

        document.querySelectorAll('.js-delete-record').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                openModal(button);
            });
        });

        if (cancelButton) {
            cancelButton.addEventListener('click', closeModal);
        }

        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                closeModal();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !modal.hidden) {
                closeModal();
            }
        });

        if (confirmButton) {
            confirmButton.addEventListener('click', function () {
                if (pendingForm) {
                    pendingForm.submit();
                }
            });
        }
    }

    /* ----------------------------------------------------------------------
       Filters: submit when the status dropdown changes
       ---------------------------------------------------------------------- */
    var filterForm = document.getElementById('categoryFilters') || document.getElementById('unitFilters');

    if (filterForm) {
        filterForm.querySelectorAll('.js-auto-submit').forEach(function (select) {
            select.addEventListener('change', function () {
                filterForm.submit();
            });
        });
    }
})();
