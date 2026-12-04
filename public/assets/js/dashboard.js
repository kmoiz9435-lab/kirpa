(function () {
    'use strict';

    const filterPills = Array.from(document.querySelectorAll('[data-filter-preset]'));
    const customDateForm = document.getElementById('customDateForm');
    const dateFromInput = document.getElementById('filterDateFrom');
    const dateToInput = document.getElementById('filterDateTo');
    const filterStatusText = document.getElementById('filterStatusText');
    const chartRangeLabel = document.getElementById('chartRangeLabel');
    const chartColumns = document.getElementById('chartColumns');
    const chartYAxis = document.getElementById('chartYAxis');
    const chartModeButtons = Array.from(document.querySelectorAll('[data-chart-mode]'));
    const legendButtons = Array.from(document.querySelectorAll('[data-series]'));
    const chartHoverReadout = document.getElementById('chartHoverReadout');
    const chartModeCaption = document.getElementById('chartModeCaption');
    const chartTooltip = document.getElementById('chartTooltip');
    const chartEmptyBanner = document.getElementById('chartEmptyBanner');
    const chartDataNode = document.getElementById('dashboardChartData');

    if (!chartColumns || !chartDataNode) {
        return;
    }

    let chartData;
    try {
        chartData = JSON.parse(chartDataNode.textContent);
    } catch (error) {
        chartData = { daily: [], monthly: [] };
    }

    const state = {
        preset: 'month',
        mode: 'daily',
        customLabel: 'Custom Range',
        visible: { sales: true, purchases: true },
    };

    const PRESET_LABELS = {
        today: 'Today',
        week: 'This Week',
        month: 'This Month',
        custom: 'Custom Range',
    };

    function notify(message) {
        if (window.TradeAxisUI && typeof window.TradeAxisUI.showToast === 'function') {
            window.TradeAxisUI.showToast(message);
        }
    }

    function formatIsoDate(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    function initDefaultCustomDates() {
        if (!dateFromInput || !dateToInput) return;
        const today = new Date();
        const monthStart = new Date(today.getFullYear(), today.getMonth(), 1);
        dateFromInput.value = formatIsoDate(monthStart);
        dateToInput.value = formatIsoDate(today);
    }

    function getActiveRangeText() {
        return state.preset === 'custom' ? state.customLabel : PRESET_LABELS[state.preset];
    }

    function activeSeries() {
        const source = state.mode === 'daily' ? chartData.daily : chartData.monthly;
        const today = formatIsoDate(new Date());

        return (source || []).filter((row) => {
            if (state.preset === 'today') {
                return state.mode === 'daily' ? row.key === today : row.key === today.slice(0, 7);
            }
            if (state.preset === 'week') {
                return true; // server supplies the last seven days
            }
            if (state.preset === 'month') {
                return state.mode === 'daily'
                    ? row.key.startsWith(today.slice(0, 7))
                    : row.key === today.slice(0, 7);
            }
            if (state.preset === 'custom') {
                const from = dateFromInput && dateFromInput.value ? dateFromInput.value : '';
                const to = dateToInput && dateToInput.value ? dateToInput.value : '';
                if (!from || !to) return true;
                return row.key >= from.slice(0, 7) && row.key <= to.slice(0, 7);
            }
            return true;
        });
    }

    function niceMax(value) {
        if (value <= 0) return 100;
        const magnitude = Math.pow(10, Math.floor(Math.log10(value)));
        return Math.ceil(value / magnitude) * magnitude;
    }

    function shortNumber(value) {
        if (value >= 1000000) return (value / 1000000).toFixed(1) + 'M';
        if (value >= 1000) return (value / 1000).toFixed(1) + 'k';
        return String(Math.round(value));
    }

    function renderYAxis(max) {
        if (!chartYAxis) return;
        chartYAxis.innerHTML = '';
        [1, 0.75, 0.5, 0.25, 0].forEach((factor) => {
            const span = document.createElement('span');
            span.textContent = shortNumber(max * factor);
            chartYAxis.appendChild(span);
        });
    }

    function svgElement(name, attributes) {
        const element = document.createElementNS('http://www.w3.org/2000/svg', name);
        Object.entries(attributes || {}).forEach(([key, value]) => element.setAttribute(key, value));
        return element;
    }

    function showTooltip(event, row) {
        if (!chartTooltip) return;
        chartTooltip.innerHTML = `<strong>${row.label}</strong><br>Sales: ${Number(row.sales).toFixed(2)}<br>Purchases: ${Number(row.purchases).toFixed(2)}`;
        chartTooltip.hidden = false;

        const rect = chartColumns.getBoundingClientRect();
        const x = event.clientX - rect.left + 12;
        const y = event.clientY - rect.top - 10;
        chartTooltip.style.left = Math.min(Math.max(0, x), Math.max(0, rect.width - 170)) + 'px';
        chartTooltip.style.top = Math.max(0, y) + 'px';

        if (chartHoverReadout) {
            chartHoverReadout.textContent = `${row.label} — Sales: ${Number(row.sales).toFixed(2)} · Purchases: ${Number(row.purchases).toFixed(2)}`;
        }
    }

    function hideTooltip() {
        if (chartTooltip) chartTooltip.hidden = true;
    }

    function renderChart() {
        const rows = activeSeries();
        const hasData = rows.some((row) => Number(row.sales) > 0 || Number(row.purchases) > 0);

        if (chartEmptyBanner) chartEmptyBanner.hidden = hasData;

        if (!hasData) {
            chartColumns.innerHTML = '';
            if (chartYAxis) chartYAxis.innerHTML = '';
            if (chartHoverReadout) chartHoverReadout.textContent = 'No confirmed transactions in this period.';
            return;
        }

        const width = Math.max(chartColumns.clientWidth || 620, 320);
        const height = 224;
        const bottom = 26;
        const top = 12;
        const drawableHeight = height - bottom - top;
        const maxValue = niceMax(Math.max(
            ...rows.map((row) => Math.max(Number(row.sales) || 0, Number(row.purchases) || 0))
        ));

        renderYAxis(maxValue);

        const svg = svgElement('svg', { viewBox: `0 0 ${width} ${height}`, preserveAspectRatio: 'none', role: 'img', 'aria-label': 'Sales and purchases trend' });
        const slot = rows.length > 1 ? (width - 24) / (rows.length - 1) : 0;
        const xAt = (index) => 12 + index * slot;
        const yAt = (value) => top + drawableHeight - (Number(value) / maxValue) * drawableHeight;

        const series = [
            { key: 'sales', color: '#2563eb', fill: 'rgba(37, 99, 235, 0.12)' },
            { key: 'purchases', color: '#7c3aed', fill: 'rgba(124, 58, 237, 0.10)' },
        ].filter((item) => state.visible[item.key]);

        series.forEach((item) => {
            const points = rows.map((row, index) => `${xAt(index)},${yAt(row[item.key])}`);
            const line = svgElement('polyline', {
                points: points.join(' '),
                fill: 'none',
                stroke: item.color,
                'stroke-width': 2.5,
                'stroke-linecap': 'round',
                'stroke-linejoin': 'round',
            });
            svg.appendChild(line);

            const area = svgElement('polygon', {
                points: `12,${top + drawableHeight} ${points.join(' ')} ${xAt(rows.length - 1)},${top + drawableHeight}`,
                fill: item.fill,
                stroke: 'none',
            });
            svg.insertBefore(area, line);

            rows.forEach((row, index) => {
                const circle = svgElement('circle', {
                    cx: xAt(index),
                    cy: yAt(row[item.key]),
                    r: 4,
                    fill: '#fff',
                    stroke: item.color,
                    'stroke-width': 2.5,
                    class: 'chart-point',
                    tabindex: 0,
                    'aria-label': `${row.label} ${item.key}: ${Number(row[item.key]).toFixed(2)}`,
                });
                circle.addEventListener('mousemove', (event) => showTooltip(event, row));
                circle.addEventListener('mouseleave', hideTooltip);
                circle.addEventListener('focus', () => {
                    if (chartHoverReadout) {
                        chartHoverReadout.textContent = `${row.label} — Sales: ${Number(row.sales).toFixed(2)} · Purchases: ${Number(row.purchases).toFixed(2)}`;
                    }
                });
                svg.appendChild(circle);
            });
        });

        rows.forEach((row, index) => {
            const label = svgElement('text', {
                x: xAt(index),
                y: height - 6,
                'text-anchor': 'middle',
                fill: '#64748b',
                'font-size': 10,
            });
            label.textContent = row.label;
            svg.appendChild(label);
        });

        chartColumns.innerHTML = '';
        chartColumns.appendChild(svg);

        if (chartModeCaption) {
            chartModeCaption.textContent = state.mode === 'daily' ? 'View: Daily breakdown' : 'View: Monthly breakdown';
        }
    }

    function updateFilterLabels() {
        const rangeText = getActiveRangeText();
        if (filterStatusText) filterStatusText.textContent = `Showing: ${rangeText}`;
        if (chartRangeLabel) chartRangeLabel.textContent = rangeText;
    }

    filterPills.forEach((pill) => {
        pill.addEventListener('click', () => {
            const preset = pill.getAttribute('data-filter-preset');
            if (!preset) return;
            state.preset = preset;
            filterPills.forEach((btn) => {
                const active = btn === pill;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', String(active));
            });
            if (customDateForm) customDateForm.hidden = preset !== 'custom';
            if (preset === 'custom' && dateFromInput && dateToInput && dateFromInput.value && dateToInput.value) {
                state.customLabel = `${dateFromInput.value} to ${dateToInput.value}`;
            }
            updateFilterLabels();
            renderChart();
        });
    });

    if (customDateForm) {
        customDateForm.addEventListener('submit', (event) => {
            event.preventDefault();
            const from = dateFromInput ? dateFromInput.value : '';
            const to = dateToInput ? dateToInput.value : '';
            if (!from || !to) {
                notify('Please select both From and To dates.');
                return;
            }
            if (from > to) {
                notify('From date cannot be later than To date.');
                return;
            }
            state.preset = 'custom';
            state.customLabel = `${from} to ${to}`;
            filterPills.forEach((btn) => {
                const active = btn.getAttribute('data-filter-preset') === 'custom';
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', String(active));
            });
            updateFilterLabels();
            renderChart();
        });
    }

    chartModeButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const mode = btn.getAttribute('data-chart-mode');
            if (!mode || mode === state.mode) return;
            state.mode = mode;
            chartModeButtons.forEach((item) => {
                const active = item === btn;
                item.classList.toggle('is-active', active);
                item.setAttribute('aria-pressed', String(active));
            });
            renderChart();
        });
    });

    legendButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const key = btn.getAttribute('data-series');
            if (!key) return;
            state.visible[key] = !state.visible[key];
            btn.setAttribute('aria-pressed', String(state.visible[key]));
            renderChart();
        });
    });

    window.addEventListener('resize', renderChart);

    initDefaultCustomDates();
    updateFilterLabels();
    renderChart();
})();
