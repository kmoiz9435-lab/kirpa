/* TradeAxis BMS — Reports & Analytics (Vanilla JS, no dependencies). */
(function () {
    'use strict';

    function toggleCustomDates() {
        var periodEl = document.getElementById('period');
        if (!periodEl) return;
        var isCustom = periodEl.value === 'custom';
        var containers = document.querySelectorAll('[data-custom-dates]');
        containers.forEach(function (el) { el.hidden = !isCustom; });
    }

    // Auto-submit period changes (and toggle custom date fields).
    var period = document.getElementById('period');
    if (period) {
        period.addEventListener('change', function () {
            toggleCustomDates();
            // Only auto-submit for non-custom presets.
            if (period.value !== 'custom') {
                var form = period.closest('form');
                if (form) form.submit();
            }
        });
        toggleCustomDates();
    }

    // Print
    document.querySelectorAll('[data-no-print]').forEach(function (btn) {
        // no-op; print buttons handled inline
    });
})();
