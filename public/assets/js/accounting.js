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
            return Array.from(journalForm.querySelectorAll('.js-journal-row'));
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
                var d = row.querySelector('.js-line-debit');
                var c = row.querySelector('.js-line-credit');
                debit += Number(d ? d.value : 0);
                credit += Number(c ? c.value : 0);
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

        journalForm.addEventListener('input', totals);
        journalForm.addEventListener('change', totals);

        if (tbody) {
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
        }

        journalForm.querySelectorAll('.js-add-side-line').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var side = btn.getAttribute('data-side');
                var container = journalForm.querySelector('.js-side-rows[data-side="' + side + '"]');
                if (!container) return;
                var first = container.querySelector('.js-journal-row');
                if (!first) return;
                var clone = first.cloneNode(true);
                clone.querySelectorAll('select').forEach(function (s) { s.value = ''; });
                clone.querySelectorAll('.js-target-value').forEach(function (h) { h.value = ''; });
                clone.querySelectorAll('.js-target-search').forEach(function (i) { i.value = ''; });
                clone.querySelectorAll('.js-target-menu').forEach(function (m) { m.hidden = true; m.innerHTML = ''; });
                clone.querySelectorAll('input[type="text"]:not(.js-target-search)').forEach(function (i) { i.value = ''; });
                clone.querySelectorAll('input[type="number"]').forEach(function (i) { i.value = '0'; });
                container.appendChild(clone);
                reindex();
                totals();
            });
        });

        journalForm.addEventListener('click', function (event) {
            var btn = event.target.closest('.js-remove-side-line');
            if (!btn) return;
            var row = btn.closest('.js-journal-row');
            var container = row ? row.closest('.js-side-rows') : null;
            if (!container || container.querySelectorAll('.js-journal-row').length <= 1) return;
            row.remove();
            reindex();
            totals();
        });

        /* AJAX searchable Account / Party combobox */
        var targetsUrl = journalForm.getAttribute('data-targets-url');
        var activeCombo = null;
        var searchTimer = null;

        function closeAllMenus() {
            journalForm.querySelectorAll('.js-target-menu').forEach(function (menu) {
                menu.hidden = true;
            });
            activeCombo = null;
        }

        function renderMenu(combo, items) {
            var menu = combo.querySelector('.js-target-menu');
            if (!menu) return;
            menu.innerHTML = '';

            if (!items || items.length === 0) {
                var empty = document.createElement('div');
                empty.className = 'target-combo-empty';
                empty.textContent = 'No matching account or party';
                menu.appendChild(empty);
                menu.hidden = false;
                return;
            }

            var lastGroup = null;
            items.forEach(function (item, idx) {
                if (item.group && item.group !== lastGroup) {
                    var grp = document.createElement('div');
                    grp.className = 'target-combo-group';
                    grp.textContent = item.group;
                    menu.appendChild(grp);
                    lastGroup = item.group;
                }
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'target-combo-item' + (idx === 0 ? ' is-active' : '');
                btn.setAttribute('data-value', item.value);
                btn.setAttribute('data-label', item.label);
                btn.textContent = item.label;
                menu.appendChild(btn);
            });
            menu.hidden = false;
        }

        function fetchTargets(combo, query) {
            if (!targetsUrl) return;
            var url = targetsUrl + '?q=' + encodeURIComponent(query || '');
            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (activeCombo === combo) {
                        renderMenu(combo, data.results || []);
                    }
                })
                .catch(function () {});
        }

        function selectComboItem(combo, value, label) {
            var hidden = combo.querySelector('.js-target-value');
            var input = combo.querySelector('.js-target-search');
            if (hidden) hidden.value = value;
            if (input) input.value = label;
            closeAllMenus();
        }

        journalForm.addEventListener('focusin', function (event) {
            var search = event.target.closest('.js-target-search');
            if (!search) return;
            var combo = search.closest('.js-target-combo');
            if (!combo) return;
            if (activeCombo && activeCombo !== combo) closeAllMenus();
            activeCombo = combo;
            fetchTargets(combo, search.value.trim());
        });

        journalForm.addEventListener('input', function (event) {
            var search = event.target.closest('.js-target-search');
            if (!search) return;
            var combo = search.closest('.js-target-combo');
            if (!combo) return;
            var hidden = combo.querySelector('.js-target-value');
            if (hidden) hidden.value = '';
            activeCombo = combo;
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                fetchTargets(combo, search.value.trim());
            }, 180);
        });

        journalForm.addEventListener('keydown', function (event) {
            var search = event.target.closest('.js-target-search');
            if (!search) return;
            var combo = search.closest('.js-target-combo');
            var menu = combo ? combo.querySelector('.js-target-menu') : null;
            if (!menu || menu.hidden) return;
            var items = Array.from(menu.querySelectorAll('.target-combo-item'));
            if (items.length === 0) return;
            var currentIdx = items.findIndex(function (el) { return el.classList.contains('is-active'); });

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                if (currentIdx >= 0) items[currentIdx].classList.remove('is-active');
                var nextIdx = (currentIdx + 1) % items.length;
                items[nextIdx].classList.add('is-active');
                items[nextIdx].scrollIntoView({ block: 'nearest' });
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                if (currentIdx >= 0) items[currentIdx].classList.remove('is-active');
                var prevIdx = (currentIdx - 1 + items.length) % items.length;
                items[prevIdx].classList.add('is-active');
                items[prevIdx].scrollIntoView({ block: 'nearest' });
            } else if (event.key === 'Enter') {
                if (currentIdx >= 0) {
                    event.preventDefault();
                    var chosen = items[currentIdx];
                    selectComboItem(combo, chosen.getAttribute('data-value'), chosen.getAttribute('data-label'));
                }
            } else if (event.key === 'Escape') {
                closeAllMenus();
            }
        });

        journalForm.addEventListener('mousedown', function (event) {
            var item = event.target.closest('.target-combo-item');
            if (!item) return;
            event.preventDefault();
            var combo = item.closest('.js-target-combo');
            if (combo) {
                selectComboItem(combo, item.getAttribute('data-value'), item.getAttribute('data-label'));
            }
        });

        document.addEventListener('click', function (event) {
            if (activeCombo && !activeCombo.contains(event.target)) {
                closeAllMenus();
            }
        });

        journalForm.addEventListener('submit', function (event) {
            reindex();
            var missingTarget = rows().find(function (row) {
                var hidden = row.querySelector('.js-target-value');
                var d = Number((row.querySelector('.js-line-debit') || {}).value || 0);
                var c = Number((row.querySelector('.js-line-credit') || {}).value || 0);
                return (d > 0 || c > 0) && hidden && !hidden.value;
            });
            if (missingTarget) {
                event.preventDefault();
                var searchInput = missingTarget.querySelector('.js-target-search');
                if (searchInput) searchInput.focus();
                notify('Please select an account or party from the search list.', 'error');
                return;
            }
            var debit = rows().reduce(function (sum, row) {
                var d = row.querySelector('.js-line-debit');
                return sum + Number(d ? d.value : 0);
            }, 0);
            var credit = rows().reduce(function (sum, row) {
                var c = row.querySelector('.js-line-credit');
                return sum + Number(c ? c.value : 0);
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
