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

    var filterForm = document.getElementById('ledgerFilters');

    if (filterForm) {
        filterForm.querySelectorAll('.js-auto-submit').forEach(function (select) {
            select.addEventListener('change', function () { filterForm.submit(); });
        });
    }

    /* Journal entry lines and balance check */
    var journalForm = document.querySelector('.js-journal-form');

    if (journalForm) {
        var tbody = journalForm.querySelector('#journalLines tbody');
        var template = document.getElementById('journalLineTemplate');
        var addButton = document.getElementById('addJournalLine');
        var debitEl = document.getElementById('journalDebit');
        var creditEl = document.getElementById('journalCredit');
        var diffEl = document.getElementById('journalDifference');

        function rows() {
            return Array.from(tbody.querySelectorAll('.js-journal-row'));
        }

        function reindex() {
            rows().forEach(function (row, index) {
                row.querySelectorAll('[name]').forEach(function (field) {
                    field.name = field.name.replace(/lines\[[^\]]+\]/, 'lines[' + index + ']');
                });
            });
        }

        function totals() {
            var debit = 0;
            var credit = 0;
            rows().forEach(function (row) {
                debit += Number(row.querySelector('.js-line-debit').value || 0);
                credit += Number(row.querySelector('.js-line-credit').value || 0);
            });
            debit = Math.round(debit * 100) / 100;
            credit = Math.round(credit * 100) / 100;

            if (debitEl) debitEl.textContent = money(debit);
            if (creditEl) creditEl.textContent = money(credit);
            if (diffEl) {
                diffEl.textContent = money(debit - credit);
                diffEl.style.color = Math.abs(debit - credit) < 0.01 ? '#047857' : '#b91c1c';
            }
        }

        tbody.addEventListener('input', totals);
        tbody.addEventListener('change', totals);

        tbody.addEventListener('click', function (event) {
            var button = event.target.closest('.js-remove-line');
            if (!button) return;
            var row = button.closest('.js-journal-row');
            if (rows().length <= 2) return;
            row.remove();
            reindex();
            totals();
        });

        if (addButton && template) {
            addButton.addEventListener('click', function () {
                var holder = document.createElement('tbody');
                holder.innerHTML = template.innerHTML.trim();
                tbody.appendChild(holder.firstElementChild);
                reindex();
                totals();
            });
        }

        journalForm.addEventListener('submit', function (event) {
            var debit = rows().reduce(function (sum, row) {
                return sum + Number(row.querySelector('.js-line-debit').value || 0);
            }, 0);
            var credit = rows().reduce(function (sum, row) {
                return sum + Number(row.querySelector('.js-line-credit').value || 0);
            }, 0);

            if (Math.abs(debit - credit) > 0.01) {
                event.preventDefault();
                notify('Total debits must equal total credits.', 'error');
                return;
            }

            var button = journalForm.querySelector('.js-submit-btn');
            if (button && !button.disabled) {
                button.disabled = true;
                button.classList.add('is-loading');
                button.innerHTML = '<span class="spinner" aria-hidden="true"></span> Posting…';
            }
        });

        totals();
    }

    var ledgerForm = document.querySelector('.js-ledger-form');

    if (ledgerForm) {
        ledgerForm.addEventListener('submit', function () {
            var button = ledgerForm.querySelector('.js-submit-btn');
            if (button && !button.disabled) {
                button.disabled = true;
                button.classList.add('is-loading');
                button.innerHTML = '<span class="spinner" aria-hidden="true"></span> Saving…';
            }
        });
    }
})();
