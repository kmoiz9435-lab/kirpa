(function (window) {
    'use strict';

    function notify(message, type) {
        if (window.TradeAxisUI && typeof window.TradeAxisUI.showToast === 'function') {
            window.TradeAxisUI.showToast(message, type);
        }
    }

    function money(value) {
        return Number(value || 0).toFixed(2);
    }

    function parseJsonScript(id) {
        var node = document.getElementById(id);
        if (!node) return [];
        try {
            return JSON.parse(node.textContent || '[]');
        } catch (e) {
            return [];
        }
    }

    function initFlashToasts() {
        document.querySelectorAll('.js-flash-toast').forEach(function (element) {
            var message = element.getAttribute('data-message');
            if (message) {
                notify(message, element.getAttribute('data-type'));
            }
        });
    }

    function initCancelModal(triggerSelector) {
        var modal = document.querySelector('.js-cancel-modal');
        if (!modal) return;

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

        document.querySelectorAll(triggerSelector).forEach(function (button) {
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

    function initAutoFilters(formId) {
        var filterForm = document.getElementById(formId);
        if (!filterForm) return;
        filterForm.querySelectorAll('.js-auto-submit').forEach(function (select) {
            select.addEventListener('change', function () {
                filterForm.submit();
            });
        });
    }

    function initForm(options) {
        var form = document.querySelector(options.formSelector);
        var tbody = document.getElementById('itemRows');
        var template = document.getElementById('itemRowTemplate');

        if (!form || !tbody || !template) {
            return;
        }

        var sharedMenu = document.createElement('div');
        sharedMenu.className = 'excel-product-menu';
        sharedMenu.setAttribute('role', 'listbox');
        sharedMenu.hidden = true;
        document.body.appendChild(sharedMenu);

        var menuState = {
            input: null,
            items: [],
            highlightedIndex: -1,
            onSelect: null,
            onClear: null
        };

        function positionSharedMenu() {
            if (!menuState.input || sharedMenu.hidden) return;
            var rect = menuState.input.getBoundingClientRect();
            var width = Math.max(rect.width, 280);
            var maxLeft = window.innerWidth - width - 12;
            var left = Math.max(8, Math.min(rect.left, maxLeft));

            sharedMenu.style.left = left + 'px';
            sharedMenu.style.width = width + 'px';

            var spaceBelow = window.innerHeight - rect.bottom - 10;
            var spaceAbove = rect.top - 10;
            if (spaceBelow < 210 && spaceAbove > spaceBelow) {
                sharedMenu.style.top = 'auto';
                sharedMenu.style.bottom = (window.innerHeight - rect.top + 3) + 'px';
                sharedMenu.style.maxHeight = Math.min(280, Math.max(120, spaceAbove)) + 'px';
            } else {
                sharedMenu.style.bottom = 'auto';
                sharedMenu.style.top = (rect.bottom + 3) + 'px';
                sharedMenu.style.maxHeight = Math.min(280, Math.max(120, spaceBelow)) + 'px';
            }
        }

        function updateMenuHighlight(nextIndex) {
            var buttons = sharedMenu.querySelectorAll('.excel-product-option');
            if (!buttons.length) {
                menuState.highlightedIndex = -1;
                return;
            }
            if (nextIndex < 0) nextIndex = buttons.length - 1;
            if (nextIndex >= buttons.length) nextIndex = 0;
            menuState.highlightedIndex = nextIndex;

            buttons.forEach(function (el, idx) {
                var isActive = idx === menuState.highlightedIndex;
                el.classList.toggle('is-active', isActive);
                if (isActive) el.scrollIntoView({ block: 'nearest' });
            });
        }

        function closeSharedMenu() {
            sharedMenu.hidden = true;
            menuState.input = null;
            menuState.items = [];
            menuState.highlightedIndex = -1;
            menuState.onSelect = null;
            menuState.onClear = null;
        }

        function openSharedMenu(config) {
            menuState.input = config.input;
            menuState.items = config.items || [];
            menuState.onSelect = config.onSelect;
            menuState.onClear = config.onClear || null;
            menuState.highlightedIndex = -1;
            sharedMenu.innerHTML = '';

            if (config.clearLabel && menuState.onClear) {
                var clearBtn = document.createElement('button');
                clearBtn.type = 'button';
                clearBtn.className = 'excel-product-option';
                var clearMain = document.createElement('span');
                clearMain.className = 'excel-option-main';
                var clearTitle = document.createElement('strong');
                clearTitle.textContent = config.clearLabel;
                clearMain.appendChild(clearTitle);
                clearBtn.appendChild(clearMain);
                clearBtn.addEventListener('mousedown', function (event) {
                    event.preventDefault();
                    var cb = menuState.onClear;
                    closeSharedMenu();
                    if (cb) cb();
                });
                sharedMenu.appendChild(clearBtn);
            }

            if (!menuState.items.length) {
                var empty = document.createElement('div');
                empty.className = 'excel-product-empty';
                empty.textContent = config.emptyText || 'No matching record found';
                sharedMenu.appendChild(empty);
            } else {
                menuState.items.forEach(function (item, idx) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'excel-product-option';
                    if (config.selectedId && String(item.id) === String(config.selectedId)) {
                        btn.classList.add('is-selected');
                    }

                    var main = document.createElement('span');
                    main.className = 'excel-option-main';
                    var title = document.createElement('strong');
                    title.textContent = item.title;
                    main.appendChild(title);

                    if (item.meta) {
                        var meta = document.createElement('span');
                        meta.className = 'excel-option-meta';
                        meta.textContent = item.meta;
                        main.appendChild(meta);
                    }
                    btn.appendChild(main);

                    if (item.badge || item.sideText) {
                        var side = document.createElement('span');
                        side.className = 'excel-option-side';
                        if (item.badge) {
                            var badge = document.createElement('span');
                            badge.className = 'excel-option-tag';
                            badge.textContent = item.badge;
                            side.appendChild(badge);
                        }
                        if (item.sideText) {
                            var sideText = document.createElement('span');
                            sideText.className = 'excel-option-price';
                            sideText.textContent = item.sideText;
                            side.appendChild(sideText);
                        }
                        btn.appendChild(side);
                    }

                    btn.addEventListener('mousedown', function (event) {
                        event.preventDefault();
                        if (menuState.onSelect) menuState.onSelect(item.raw);
                    });

                    btn.addEventListener('mouseenter', function () {
                        updateMenuHighlight(idx + (config.clearLabel ? 1 : 0));
                    });

                    sharedMenu.appendChild(btn);
                });

                if (config.autoHighlightFirst) {
                    updateMenuHighlight(config.clearLabel ? 1 : 0);
                }
            }

            sharedMenu.hidden = false;
            positionSharedMenu();
        }

        function filterRanked(list, queryText, fieldsFn) {
            var q = (queryText || '').toLowerCase().trim();
            if (!q) return list.slice(0, 50);

            var tokens = q.split(/\s+/).filter(Boolean);
            var scored = [];

            for (var i = 0; i < list.length; i++) {
                var item = list[i];
                var meta = fieldsFn(item);
                var haystack = (meta.primary + ' ' + meta.secondary + ' ' + (meta.extra || '')).toLowerCase();

                var matches = true;
                for (var t = 0; t < tokens.length; t++) {
                    if (haystack.indexOf(tokens[t]) === -1) {
                        matches = false;
                        break;
                    }
                }
                if (!matches) continue;

                var score = 3;
                var exactList = meta.exact || [];
                if (exactList.some(function (val) { return val && val.toLowerCase() === q; }) ||
                    (item.label && item.label.toLowerCase() === q)) {
                    score = 0;
                } else if (meta.primary.toLowerCase().indexOf(q) === 0 || meta.secondary.toLowerCase().indexOf(q) === 0) {
                    score = 1;
                }
                scored.push({ item: item, score: score });
            }

            scored.sort(function (a, b) {
                if (a.score !== b.score) return a.score - b.score;
                return (fieldsFn(a.item).primary || '').localeCompare(fieldsFn(b.item).primary || '');
            });

            return scored.slice(0, 50).map(function (entry) { return entry.item; });
        }

        function bindEntityCombo(config) {
            var searchInput = document.getElementById(config.searchId);
            var hiddenInput = document.getElementById(config.hiddenId);
            if (!searchInput || !hiddenInput) return;

            var list = parseJsonScript(config.catalogId);

            function renderOptions(query) {
                var matches = filterRanked(list, query, config.fields);
                openSharedMenu({
                    input: searchInput,
                    items: matches.map(function (entry) {
                        var info = config.fields(entry);
                        return {
                            id: entry.id,
                            title: entry.name,
                            meta: [entry.code, entry.mobile].filter(Boolean).join(' · '),
                            raw: entry,
                            sideText: info.sideText || ''
                        };
                    }),
                    selectedId: hiddenInput.value,
                    clearLabel: config.clearLabel || '',
                    emptyText: config.emptyText,
                    autoHighlightFirst: (query || '').trim() !== '',
                    onClear: function () {
                        hiddenInput.value = '';
                        searchInput.value = '';
                        searchInput.classList.remove('is-invalid');
                        if (config.onChange) config.onChange(null);
                    },
                    onSelect: function (entry) {
                        hiddenInput.value = String(entry.id);
                        searchInput.value = entry.label;
                        searchInput.classList.remove('is-invalid');
                        closeSharedMenu();
                        if (config.onChange) config.onChange(entry);
                        if (config.nextFocusSelector) {
                            var target = document.querySelector(config.nextFocusSelector);
                            if (target) target.focus();
                        }
                    }
                });
            }

            searchInput.addEventListener('focus', function () {
                var hasSelected = Boolean(hiddenInput.value);
                renderOptions(hasSelected ? '' : searchInput.value);
                if (hasSelected) searchInput.select();
            });

            searchInput.addEventListener('input', function () {
                hiddenInput.value = '';
                if (searchInput.value.trim() === '' && config.onChange) {
                    config.onChange(null);
                }
                renderOptions(searchInput.value);
            });

            searchInput.addEventListener('blur', function (event) {
                if (event.relatedTarget && sharedMenu.contains(event.relatedTarget)) return;
                if (!hiddenInput.value && searchInput.value.trim() !== '') {
                    var q = searchInput.value.trim().toLowerCase();
                    var exact = list.find(function (entry) {
                        return (entry.label && entry.label.toLowerCase() === q) ||
                            (entry.code && entry.code.toLowerCase() === q) ||
                            (entry.name && entry.name.toLowerCase() === q);
                    });
                    if (exact) {
                        hiddenInput.value = String(exact.id);
                        searchInput.value = exact.label;
                        searchInput.classList.remove('is-invalid');
                        if (config.onChange) config.onChange(exact);
                    }
                }
                setTimeout(function () {
                    if (document.activeElement !== menuState.input) closeSharedMenu();
                }, 60);
            });

            searchInput.addEventListener('keydown', function (event) {
                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    if (sharedMenu.hidden || menuState.input !== searchInput) renderOptions(searchInput.value);
                    updateMenuHighlight(menuState.highlightedIndex + 1);
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    if (!sharedMenu.hidden) updateMenuHighlight(menuState.highlightedIndex - 1);
                } else if (event.key === 'Escape') {
                    closeSharedMenu();
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    if (config.clearLabel && menuState.highlightedIndex === 0) {
                        hiddenInput.value = '';
                        searchInput.value = '';
                        closeSharedMenu();
                        if (config.onChange) config.onChange(null);
                        return;
                    }
                    var matches = filterRanked(list, searchInput.value, config.fields);
                    var offset = config.clearLabel ? 1 : 0;
                    var idx = menuState.highlightedIndex >= offset ? menuState.highlightedIndex - offset : 0;
                    var picked = matches[idx] || matches[0];
                    if (picked) {
                        hiddenInput.value = String(picked.id);
                        searchInput.value = picked.label;
                        searchInput.classList.remove('is-invalid');
                        closeSharedMenu();
                        if (config.onChange) config.onChange(picked);
                        if (config.nextFocusSelector) {
                            var nextEl = document.querySelector(config.nextFocusSelector);
                            if (nextEl) nextEl.focus();
                        }
                    }
                }
            });
        }

        window.addEventListener('resize', positionSharedMenu);
        window.addEventListener('scroll', positionSharedMenu, true);
        document.addEventListener('click', function (event) {
            if (!sharedMenu.hidden && !sharedMenu.contains(event.target) &&
                (!menuState.input || event.target !== menuState.input)) {
                closeSharedMenu();
            }
        });

        var catalogList = parseJsonScript('productCatalogData');
        var catalogMap = Object.create(null);
        catalogList.forEach(function (product) {
            catalogMap[String(product.id)] = product;
        });

        var addRowBtn = document.getElementById('addRowBtn');

        function rows() {
            return Array.from(tbody.querySelectorAll('.js-item-row'));
        }

        function reindex() {
            rows().forEach(function (row, index) {
                row.dataset.index = String(index);
                var numCell = row.querySelector('.js-row-num');
                if (numCell) numCell.textContent = String(index + 1);
                row.querySelectorAll('[name]').forEach(function (field) {
                    field.name = field.name.replace(/items\[[^\]]+\]/, 'items[' + index + ']');
                });
            });
        }

        function autoFillGrossWeight(row) {
            if (!row) return;
            var qtyEl = row.querySelector('.js-qty');
            var grossEl = row.querySelector('.js-gross-wt');
            var unitSelect = row.querySelector('.js-unit-select');
            if (!qtyEl || !grossEl) return;
            if (grossEl.dataset.manualEdited === 'true') return;

            var qty = Number(qtyEl.value || 0);
            var conversion = 1;
            if (unitSelect && unitSelect.selectedIndex >= 0) {
                var opt = unitSelect.options[unitSelect.selectedIndex];
                if (opt && opt.dataset) {
                    conversion = Number(opt.dataset.factor || opt.dataset.conversion || 1) || 1;
                }
            }
            grossEl.value = qty > 0 ? Math.round(qty * conversion * 1000) / 1000 : 0;
        }

        function syncUnitName(row) {
            var unitSelect = row.querySelector('.js-unit-select');
            var unitNameInput = row.querySelector('.js-unit-name');
            if (!unitSelect || !unitNameInput) return;
            var selectedOption = unitSelect.options[unitSelect.selectedIndex];
            unitNameInput.value = selectedOption
                ? (selectedOption.dataset.unitName || selectedOption.textContent || '')
                : '';
        }

        function populateUnitOptions(row, product, preferredUnitId) {
            var unitSelect = row.querySelector('.js-unit-select');
            if (!unitSelect) return;
            unitSelect.innerHTML = '';

            if (!product) {
                var placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = 'Unit';
                unitSelect.appendChild(placeholder);
                syncUnitName(row);
                return;
            }

            var units = Array.isArray(product.units) ? product.units : [];
            if (units.length > 0) {
                var targetId = preferredUnitId !== undefined && preferredUnitId !== null && preferredUnitId !== ''
                    ? String(preferredUnitId)
                    : (product.unit_id ? String(product.unit_id) : String(units[0].id));

                units.forEach(function (u) {
                    var opt = document.createElement('option');
                    opt.value = u.id !== null && u.id !== undefined ? String(u.id) : '';
                    opt.textContent = u.short || u.name || 'Unit';
                    opt.dataset.unitName = u.name || u.short || 'Unit';
                    opt.dataset.factor = String(u.factor || 1);
                    if (opt.value === targetId) opt.selected = true;
                    unitSelect.appendChild(opt);
                });
            } else {
                var fallback = document.createElement('option');
                fallback.value = product.unit_id ? String(product.unit_id) : '';
                fallback.textContent = product.unit_short || product.unit_name || 'Unit';
                fallback.dataset.unitName = product.unit_name || product.unit_short || 'Unit';
                fallback.selected = true;
                unitSelect.appendChild(fallback);
            }
            syncUnitName(row);
        }

        function applyProductToRow(row, product, opts) {
            opts = opts || {};
            var searchInput = row.querySelector('.js-product-search');
            var idInput = row.querySelector('.js-product-id');
            var priceInput = row.querySelector('.js-price');

            var prevId = idInput ? idInput.value : '';
            if (idInput) idInput.value = String(product.id);
            if (searchInput) {
                searchInput.value = product.label || product.name;
                searchInput.classList.remove('is-invalid');
            }

            populateUnitOptions(row, product, opts.unitId);

            if (priceInput) {
                var productChanged = prevId !== String(product.id);
                if (opts.overwritePrice || productChanged || !priceInput.value || Number(priceInput.value) === 0) {
                    priceInput.value = product.price || 0;
                }
            }

            recalculate();
        }

        function clearRowProduct(row, keepSearchText) {
            var searchInput = row.querySelector('.js-product-search');
            var idInput = row.querySelector('.js-product-id');
            if (idInput) idInput.value = '';
            if (searchInput && !keepSearchText) searchInput.value = '';
            populateUnitOptions(row, null, null);
        }

        function initExistingRow(row) {
            var idInput = row.querySelector('.js-product-id');
            var unitSelect = row.querySelector('.js-unit-select');
            var productId = idInput ? idInput.value : '';
            if (productId && catalogMap[productId]) {
                var product = catalogMap[productId];
                var currentUnitId = unitSelect ? unitSelect.value : '';
                var searchInput = row.querySelector('.js-product-search');
                if (searchInput && !searchInput.value) {
                    searchInput.value = product.label || product.name;
                }
                populateUnitOptions(row, product, currentUnitId);
            } else {
                syncUnitName(row);
            }
        }

        function recalculate() {
            var subtotal = 0;
            var totalQty = 0;

            rows().forEach(function (row) {
                var qtyEl = row.querySelector('.js-qty');
                var grossEl = row.querySelector('.js-gross-wt');
                var tareEl = row.querySelector('.js-tare-wt');
                var claimEl = row.querySelector('.js-claim-wt');
                var netWtEl = row.querySelector('.js-net-wt');
                var rateTypeEl = row.querySelector('.js-rate-type');
                var claimRateEl = row.querySelector('.js-claim-rate');

                var hasGross = grossEl && grossEl.value !== '';
                var netWeight = null;
                if (hasGross) {
                    var grossWt = Number(grossEl.value || 0);
                    var tareWt = Number(tareEl ? tareEl.value || 0 : 0);
                    var claimWt = Number(claimEl ? claimEl.value || 0 : 0);
                    netWeight = Math.max(0, Math.round((grossWt - tareWt - claimWt) * 1000) / 1000);
                    if (netWtEl) netWtEl.value = netWeight;
                } else if (netWtEl) {
                    netWtEl.value = '';
                }

                var quantity = Number(qtyEl.value || 0);
                var billedWeight = netWeight !== null ? netWeight : quantity;
                var rateType = rateTypeEl ? rateTypeEl.value : 'kg';
                var effectiveQty = rateType === '40kg' ? (billedWeight / 40) : billedWeight;
                var price = Number(row.querySelector('.js-price').value || 0);
                var claimRate = Number(claimRateEl ? claimRateEl.value || 0 : 0);
                var netRate = Math.max(0, price - claimRate);
                var discEl = row.querySelector('.js-discount');
                var discount = Number(discEl ? discEl.value || 0 : 0);
                var total = Math.max(0, Math.round((effectiveQty * netRate - discount) * 100) / 100);

                row.querySelector('.js-line-total').textContent = money(total);
                subtotal = Math.round((subtotal + total) * 100) / 100;
                totalQty += quantity;
            });

            var discountType = document.getElementById('discount_type');
            var discountValue = document.getElementById('discount_value');
            var freightInput = document.getElementById('freight_charges');
            var otherChargesInput = document.getElementById('other_charges');
            var packingAmountInput = document.getElementById('packing_amount');
            var paidInput = document.getElementById('paid_amount');

            var type = discountType ? discountType.value : 'fixed';
            var value = Number(discountValue ? discountValue.value : 0);
            var discountAmount = type === 'percent'
                ? Math.round(subtotal * value / 100 * 100) / 100
                : Math.min(value, subtotal);
            var freight = Math.max(0, Math.round(Number(freightInput ? freightInput.value : 0) * 100) / 100);
            var otherCharges = Math.max(0, Math.round(Number(otherChargesInput ? otherChargesInput.value : 0) * 100) / 100);
            var packingAmount = Math.max(0, Math.round(Number(packingAmountInput ? packingAmountInput.value : 0) * 100) / 100);
            var chargesTotal = Math.round((freight + otherCharges + packingAmount) * 100) / 100;
            var grandTotal = Math.max(0, Math.round((subtotal - discountAmount + chargesTotal) * 100) / 100);
            var paid = Number(paidInput ? paidInput.value : 0);
            var due = Math.max(0, Math.round((grandTotal - paid) * 100) / 100);

            var subtotalEl = document.getElementById('summarySubtotal');
            var discountEl = document.getElementById('summaryDiscount');
            var chargesEl = document.getElementById('summaryCharges');
            var grandEl = document.getElementById('summaryGrandTotal');
            var dueEl = document.getElementById('summaryDue');
            var statusEl = document.getElementById('summaryPaymentStatus');
            var brokerCommEl = document.getElementById('summaryBrokerCommission');

            if (subtotalEl) subtotalEl.textContent = money(subtotal);
            if (discountEl) discountEl.textContent = money(discountAmount);
            if (chargesEl) chargesEl.textContent = money(chargesTotal);
            if (grandEl) grandEl.textContent = money(grandTotal);
            if (dueEl) dueEl.textContent = money(due);

            if (brokerCommEl) {
                var brokerHidden = document.getElementById('broker_id');
                var brokerTypeEl = document.getElementById('broker_commission_type');
                var brokerRateEl = document.getElementById('broker_commission_rate');
                var commAmount = 0;
                if (brokerHidden && brokerHidden.value) {
                    var cType = brokerTypeEl ? brokerTypeEl.value : 'percent';
                    var cRate = Number(brokerRateEl ? brokerRateEl.value : 0);
                    var commissionBase = Math.max(0, grandTotal - chargesTotal);
                    if (cType === 'percent') commAmount = Math.round(commissionBase * cRate / 100 * 100) / 100;
                    else if (cType === 'fixed') commAmount = Math.round(cRate * 100) / 100;
                    else if (cType === 'per_unit') commAmount = Math.round(totalQty * cRate * 100) / 100;
                }
                brokerCommEl.textContent = money(commAmount);
            }

            if (statusEl) {
                var status = due <= 0 ? 'paid' : (paid > 0 ? 'partial' : 'unpaid');
                statusEl.textContent = status.charAt(0).toUpperCase() + status.slice(1);
                statusEl.className = 'pay-badge pay-badge--' + status;
            }

            if (paidInput) paidInput.max = money(grandTotal);
        }

        function bindDueSchedule() {
            var baseDateEl = document.getElementById('purchase_date') || document.getElementById('sale_date');
            var creditDaysEl = document.getElementById('credit_days');
            var dueDateEl = document.getElementById('due_date');
            if (!baseDateEl || !creditDaysEl || !dueDateEl) return;

            function parseYmdUtc(ymd) {
                var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || '').trim());
                if (!m) return null;
                return Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
            }

            function formatYmdUtc(ms) {
                var d = new Date(ms);
                var y = d.getUTCFullYear();
                var m = String(d.getUTCMonth() + 1).padStart(2, '0');
                var day = String(d.getUTCDate()).padStart(2, '0');
                return y + '-' + m + '-' + day;
            }

            function syncDueFromDays() {
                var rawDays = creditDaysEl.value.trim();
                if (rawDays === '') {
                    dueDateEl.value = '';
                    return;
                }
                var baseMs = parseYmdUtc(baseDateEl.value);
                var days = Math.max(0, Math.floor(Number(rawDays) || 0));
                if (baseMs !== null) {
                    dueDateEl.value = formatYmdUtc(baseMs + days * 86400000);
                }
            }

            function syncDaysFromDue() {
                var dueMs = parseYmdUtc(dueDateEl.value);
                if (dueMs === null) {
                    creditDaysEl.value = '';
                    return;
                }
                var baseMs = parseYmdUtc(baseDateEl.value);
                if (baseMs !== null) {
                    var diffDays = Math.round((dueMs - baseMs) / 86400000);
                    creditDaysEl.value = String(Math.max(0, diffDays));
                }
            }

            creditDaysEl.addEventListener('input', syncDueFromDays);
            creditDaysEl.addEventListener('change', syncDueFromDays);
            dueDateEl.addEventListener('change', syncDaysFromDue);
            baseDateEl.addEventListener('change', function () {
                if (creditDaysEl.value.trim() !== '') {
                    syncDueFromDays();
                } else if (dueDateEl.value.trim() !== '') {
                    syncDaysFromDue();
                }
            });
        }
        bindDueSchedule();

        function addRow(focusSearch) {
            var holder = document.createElement('tbody');
            holder.innerHTML = template.innerHTML.trim();
            var row = holder.firstElementChild;
            if (!row) return null;
            tbody.appendChild(row);
            reindex();
            recalculate();

            if (focusSearch !== false) {
                var searchEl = row.querySelector('.js-product-search');
                if (searchEl) searchEl.focus();
            }
            return row;
        }

        function usedProductIdsExcept(exceptRow) {
            var set = Object.create(null);
            rows().forEach(function (r) {
                if (r === exceptRow) return;
                var pid = r.querySelector('.js-product-id')?.value;
                if (pid) set[pid] = true;
            });
            return set;
        }

        function productFields(p) {
            return {
                primary: p.name || '',
                secondary: p.sku || '',
                extra: p.barcode || '',
                exact: [p.barcode, p.sku]
            };
        }

        function chooseProduct(row, product) {
            if (!row) return;
            var usedMap = usedProductIdsExcept(row);
            if (usedMap[String(product.id)]) {
                notify(product.name + ' is already in another row of this invoice.', 'error');
                closeSharedMenu();
                return;
            }

            applyProductToRow(row, product, { overwritePrice: true });
            closeSharedMenu();

            var askPacking = !!row.closest('[data-ask-packing="1"]');
            var units = Array.isArray(product.units) ? product.units : [];
            var modal = document.getElementById('packingChoiceModal');

            if (askPacking && units.length > 1 && modal) {
                var titleEl = document.getElementById('packingChoiceProduct');
                var optsEl = document.getElementById('packingChoiceOptions');
                var closeBtn = document.getElementById('packingChoiceClose');
                if (titleEl) titleEl.textContent = product.name + ' — Bag wise sale ya Loose?';
                if (optsEl) {
                    optsEl.innerHTML = '';
                    units.forEach(function (u) {
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'btn ' + (u.is_base ? 'btn-outline' : 'btn-primary');
                        btn.style.justifyContent = 'space-between';
                        btn.style.width = '100%';
                        btn.textContent = (u.short || u.name || 'Unit') + (u.is_base ? ' — Loose sale' : ' — Bag wise sale');
                        btn.addEventListener('click', function () {
                            var unitSelect = row.querySelector('.js-unit-select');
                            if (unitSelect) {
                                unitSelect.value = u.id !== null && u.id !== undefined ? String(u.id) : '';
                                syncUnitName(row);
                                recalculate();
                            }
                            modal.hidden = true;
                            modal.style.display = 'none';
                            var qEl = row.querySelector('.js-qty');
                            if (qEl) { qEl.focus(); qEl.select(); }
                        });
                        optsEl.appendChild(btn);
                    });
                }
                if (closeBtn) {
                    closeBtn.onclick = function () {
                        modal.hidden = true;
                        modal.style.display = 'none';
                        var qEl = row.querySelector('.js-qty');
                        if (qEl) { qEl.focus(); qEl.select(); }
                    };
                }
                modal.hidden = false;
                modal.style.display = 'flex';
                return;
            }

            var qtyInput = row.querySelector('.js-qty');
            if (qtyInput) {
                qtyInput.focus();
                qtyInput.select();
            }
        }

        function openProductMenuFor(searchInput, row, query) {
            var matches = filterRanked(catalogList, query, productFields);
            var usedMap = usedProductIdsExcept(row);
            var currentId = row.querySelector('.js-product-id')?.value || '';

            var warehouseSelect = form.querySelector('select[name="warehouse_id"]');
            var selectedWarehouseId = warehouseSelect ? String(warehouseSelect.value || '') : '';

            openSharedMenu({
                input: searchInput,
                selectedId: currentId,
                emptyText: 'No matching product found',
                autoHighlightFirst: (query || '').trim() !== '',
                items: matches.map(function (p) {
                    var stockLabel = '';
                    if (options.showStock) {
                        var displayStock = p.stock;
                        if (selectedWarehouseId && p.warehouse_stocks && typeof p.warehouse_stocks === 'object') {
                            displayStock = Object.prototype.hasOwnProperty.call(p.warehouse_stocks, selectedWarehouseId)
                                ? p.warehouse_stocks[selectedWarehouseId]
                                : 0;
                        }
                        if (displayStock !== undefined && displayStock !== null) {
                            stockLabel = 'Stock: ' + Number(displayStock).toFixed(2);
                        }
                    }
                    return {
                        id: p.id,
                        title: p.name,
                        meta: [p.sku, p.barcode, stockLabel].filter(Boolean).join(' · '),
                        badge: usedMap[String(p.id)] ? 'In sheet' : '',
                        sideText: money(p.price) + (p.unit_short ? ' / ' + p.unit_short : ''),
                        raw: p
                    };
                }),
                onSelect: function (product) {
                    chooseProduct(row, product);
                }
            });
        }

        tbody.addEventListener('focusin', function (event) {
            var searchInput = event.target.closest('.js-product-search');
            if (searchInput) {
                var row = searchInput.closest('.js-item-row');
                var hasSelected = Boolean(row.querySelector('.js-product-id')?.value);
                openProductMenuFor(searchInput, row, hasSelected ? '' : searchInput.value);
                if (hasSelected) searchInput.select();
            }
        });

        tbody.addEventListener('input', function (event) {
            var searchInput = event.target.closest('.js-product-search');
            if (searchInput) {
                var row = searchInput.closest('.js-item-row');
                clearRowProduct(row, true);
                openProductMenuFor(searchInput, row, searchInput.value);
                recalculate();
                return;
            }
            if (event.target.classList.contains('js-gross-wt')) {
                event.target.dataset.manualEdited = event.target.value !== '' ? 'true' : 'false';
            }
            if (event.target.classList.contains('js-qty')) {
                autoFillGrossWeight(event.target.closest('.js-item-row'));
            }
            if (event.target.closest('.js-item-row')) recalculate();
        });

        tbody.addEventListener('change', function (event) {
            var row = event.target.closest('.js-item-row');
            if (!row) return;
            if (event.target.classList.contains('js-unit-select')) {
                syncUnitName(row);
                autoFillGrossWeight(row);
            }
            recalculate();
        });

        tbody.addEventListener('focusout', function (event) {
            var searchInput = event.target.closest('.js-product-search');
            if (!searchInput) return;

            var related = event.relatedTarget;
            if (related && sharedMenu.contains(related)) return;

            var row = searchInput.closest('.js-item-row');
            var idInput = row ? row.querySelector('.js-product-id') : null;
            if (row && idInput && !idInput.value && searchInput.value.trim() !== '') {
                var q = searchInput.value.trim().toLowerCase();
                var exact = catalogList.find(function (p) {
                    return (p.barcode && p.barcode.toLowerCase() === q) ||
                        (p.sku && p.sku.toLowerCase() === q) ||
                        (p.label && p.label.toLowerCase() === q);
                });
                if (exact && !usedProductIdsExcept(row)[String(exact.id)]) {
                    applyProductToRow(row, exact, { overwritePrice: true });
                }
            }

            setTimeout(function () {
                if (document.activeElement !== menuState.input) closeSharedMenu();
            }, 60);
        });

        tbody.addEventListener('keydown', function (event) {
            var searchInput = event.target.closest('.js-product-search');
            if (searchInput) {
                var row = searchInput.closest('.js-item-row');
                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    if (sharedMenu.hidden || menuState.input !== searchInput) openProductMenuFor(searchInput, row, searchInput.value);
                    updateMenuHighlight(menuState.highlightedIndex + 1);
                    return;
                }
                if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    if (!sharedMenu.hidden) updateMenuHighlight(menuState.highlightedIndex - 1);
                    return;
                }
                if (event.key === 'Escape') {
                    closeSharedMenu();
                    return;
                }
                if (event.key === 'Enter') {
                    event.preventDefault();
                    var matches = filterRanked(catalogList, searchInput.value, productFields);
                    var pickIndex = menuState.highlightedIndex >= 0 ? menuState.highlightedIndex : 0;
                    var picked = (!sharedMenu.hidden && menuState.items[pickIndex]?.raw) || matches[0];
                    if (picked) chooseProduct(row, picked);
                    return;
                }
            }

            if (event.key === 'Enter') {
                var rowEl = event.target.closest('.js-item-row');
                if (!rowEl) return;

                if (event.target.classList.contains('js-qty')) {
                    event.preventDefault();
                    var priceEl = rowEl.querySelector('.js-price');
                    if (priceEl) { priceEl.focus(); priceEl.select(); }
                } else if (event.target.classList.contains('js-price')) {
                    event.preventDefault();
                    var discEl = rowEl.querySelector('.js-discount');
                    if (discEl) {
                        discEl.focus();
                        discEl.select();
                    } else {
                        var allRowsFromPrice = rows();
                        var idxFromPrice = allRowsFromPrice.indexOf(rowEl);
                        if (idxFromPrice >= 0 && idxFromPrice < allRowsFromPrice.length - 1) {
                            var nextS = allRowsFromPrice[idxFromPrice + 1].querySelector('.js-product-search');
                            if (nextS) nextS.focus();
                        } else {
                            addRow(true);
                        }
                    }
                } else if (event.target.classList.contains('js-discount')) {
                    event.preventDefault();
                    var allRows = rows();
                    var rowIdx = allRows.indexOf(rowEl);
                    if (rowIdx >= 0 && rowIdx < allRows.length - 1) {
                        var nextSearch = allRows[rowIdx + 1].querySelector('.js-product-search');
                        if (nextSearch) nextSearch.focus();
                    } else {
                        addRow(true);
                    }
                }
            }
        });

        tbody.addEventListener('click', function (event) {
            var button = event.target.closest('.js-remove-item');
            if (!button) return;
            var row = button.closest('.js-item-row');
            var current = rows();

            if (current.length === 1) {
                clearRowProduct(row, false);
                row.querySelector('.js-qty').value = 3200;
                row.querySelector('.js-price').value = 0;
                var remDisc = row.querySelector('.js-discount');
                if (remDisc) remDisc.value = 0;
                row.querySelector('.js-product-search')?.classList.remove('is-invalid');
            } else {
                row.remove();
                reindex();
            }
            closeSharedMenu();
            recalculate();
        });

        if (addRowBtn) {
            addRowBtn.addEventListener('click', function () {
                addRow(true);
            });
        }

        ['discount_type', 'discount_value', 'freight_charges', 'other_charges', 'packing_amount', 'paid_amount', 'broker_commission_type', 'broker_commission_rate'].forEach(function (id) {
            var element = document.getElementById(id);
            if (element) {
                element.addEventListener('input', recalculate);
                element.addEventListener('change', recalculate);
            }
        });

        bindEntityCombo({
            searchId: 'partySearch',
            hiddenId: 'party_id',
            catalogId: 'partyCatalogData',
            emptyText: options.emptyPartyText || 'No matching party found',
            nextFocusSelector: '.js-product-search',
            fields: function (p) {
                return {
                    primary: p.name || '',
                    secondary: p.code || '',
                    extra: p.mobile || '',
                    exact: [p.code, p.mobile]
                };
            }
        });

        bindEntityCombo({
            searchId: 'brokerSearch',
            hiddenId: 'broker_id',
            catalogId: 'brokerCatalogData',
            clearLabel: 'No broker',
            emptyText: 'No matching broker found',
            fields: function (b) {
                return {
                    primary: b.name || '',
                    secondary: b.code || '',
                    extra: b.mobile || '',
                    exact: [b.code, b.mobile]
                };
            },
            onChange: function (broker) {
                var typeEl = document.getElementById('broker_commission_type');
                var rateEl = document.getElementById('broker_commission_rate');
                if (broker) {
                    var defaultRate = Number(broker.default_commission_rate || 0);
                    if (defaultRate > 0) {
                        if (typeEl && broker.commission_type) typeEl.value = broker.commission_type;
                        if (rateEl) rateEl.value = broker.default_commission_rate;
                    }
                } else if (rateEl) {
                    rateEl.value = 0;
                }
                recalculate();
            }
        });

        rows().forEach(initExistingRow);
        reindex();
        recalculate();

        form.addEventListener('submit', function (event) {
            var partyHidden = document.getElementById('party_id');
            var partySearch = document.getElementById('partySearch');
            if (partyHidden && !partyHidden.value) {
                event.preventDefault();
                if (partySearch) {
                    partySearch.classList.add('is-invalid');
                    partySearch.focus();
                }
                notify(options.missingPartyMessage || 'Select a party from the search list.', 'error');
                return;
            }

            var currentRows = rows();
            var filledRows = currentRows.filter(function (r) {
                return Boolean(r.querySelector('.js-product-id')?.value);
            });

            if (filledRows.length > 0 && filledRows.length < currentRows.length) {
                currentRows.forEach(function (r) {
                    if (!r.querySelector('.js-product-id')?.value) r.remove();
                });
                reindex();
            }

            var invalidRow = rows().find(function (r) {
                return !r.querySelector('.js-product-id')?.value;
            });

            if (invalidRow) {
                event.preventDefault();
                var searchBox = invalidRow.querySelector('.js-product-search');
                if (searchBox) {
                    searchBox.classList.add('is-invalid');
                    searchBox.focus();
                }
                notify('Select a product from the list for every row.', 'error');
                return;
            }

            var button = form.querySelector('.js-submit-btn');
            if (!button || button.disabled) return;
            button.disabled = true;
            button.classList.add('is-loading');
            button.innerHTML = '<span class="spinner" aria-hidden="true"></span> Saving…';
        });

        /* Move focus to next field on Enter instead of submitting (Purchase & Sale) */
        form.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter' || event.defaultPrevented) return;
            var target = event.target;
            if (!target) return;
            var tag = target.tagName;
            if (tag === 'TEXTAREA' || tag === 'BUTTON' || (tag === 'INPUT' && (target.type === 'submit' || target.type === 'button' || target.type === 'checkbox'))) {
                return;
            }
            event.preventDefault();
            var focusables = Array.from(form.querySelectorAll('input:not([type="hidden"]):not([disabled]):not([readonly]), select:not([disabled]), textarea:not([disabled])'))
                .filter(function (el) {
                    return el.offsetParent !== null && !el.closest('[hidden]');
                });
            var idx = focusables.indexOf(target);
            if (idx >= 0 && idx < focusables.length - 1) {
                focusables[idx + 1].focus();
                if (typeof focusables[idx + 1].select === 'function' && focusables[idx + 1].tagName === 'INPUT') {
                    try { focusables[idx + 1].select(); } catch (e) {}
                }
            }
        });
    }

    window.TradeAxisInvoiceSheet = {
        initFlashToasts: initFlashToasts,
        initCancelModal: initCancelModal,
        initAutoFilters: initAutoFilters,
        initForm: initForm
    };
})(window);
