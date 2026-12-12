/**
 * @file analytics-periods.js
 * @description Reports period switcher (daily / weekly / monthly / yearly).
 * Monthly is the server-rendered default; on init this module replaces the
 * fallback bars with a line chart (markers per bucket) so zero periods stay
 * visible on the baseline and sparse/skewed series stay readable. A
 * Linear/Log toggle compresses bulk movements so smaller ones remain
 * visible. Switching periods re-renders from the embedded #analyticsData
 * datasets, so each day/week gets its own point instead of accumulating
 * into the current month.
 */

function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = value ?? '';
    return div.innerHTML;
}

const SUBS = {
    daily: ['Units received in the last 30 days', 'Units dispatched in the last 30 days'],
    weekly: ['Units received in the last 12 weeks', 'Units dispatched in the last 12 weeks'],
    monthly: ['Units received this year', 'Units dispatched this year'],
    yearly: ['Units received in selected years', 'Units dispatched in selected years'],
};

export function initAnalyticsPeriods() {
    const dataEl = document.getElementById('analyticsData');
    const chart = document.getElementById('analyticsChart');
    if (!dataEl || !chart) return;

    let periods;
    try {
        periods = JSON.parse(dataEl.textContent || '{}');
    } catch {
        return;
    }

    let currentKey = 'monthly';
    let scaleMode = 'linear';

    const setText = (/** @type {string} */ id, /** @type {string} */ value) => {
        const el = document.getElementById(id);
        if (el) el.textContent = value;
    };
    const fmt = (/** @type {number} */ n) => Number(n || 0).toLocaleString();

    /** Height 0..1 for a value under the active scale (log compresses spikes). */
    const compress = (/** @type {number} */ value, /** @type {number} */ max) => {
        if (scaleMode === 'log') {
            return Math.log10(value + 1) / Math.log10(max + 1);
        }
        return max > 0 ? value / max : 0;
    };

    /** Y-axis tick values for the active scale. */
    const ticksFor = (/** @type {number} */ max) => {
        if (scaleMode === 'log') {
            // Decades only (the "1" tick collides with 0 on a log scale);
            // step by 100x once there would be too many labels to read.
            if (max < 10) return [0, max];
            const maxExponent = Math.floor(Math.log10(max));
            const step = maxExponent > 5 ? 2 : 1;
            const ticks = [0];
            for (let e = step; e <= maxExponent; e += step) ticks.push(10 ** e);
            return ticks;
        }
        return [0, 0.25, 0.5, 0.75, 1].map((f) => Math.round(max * f));
    };

    const renderChart = (/** @type {any} */ period) => {
        const buckets = period.buckets || [];
        const max = Math.max(1, Number(period.max || 1));
        const W = 900;
        const H = 250;
        const L = 68;
        const R = 16;
        const T = 14;
        const B = 30;
        const plotW = W - L - R;
        const plotH = H - T - B;
        const base = T + plotH;
        const x = (/** @type {number} */ i) => (buckets.length <= 1
            ? L + plotW / 2
            : L + (i * plotW) / (buckets.length - 1));
        const y = (/** @type {number} */ v) => base - compress(v, max) * plotH;

        const grid = ticksFor(max).map((tick) => {
            const ty = y(tick);
            return `<line class="analytics-grid" x1="${L}" y1="${ty}" x2="${L + plotW}" y2="${ty}" />`
                + `<text class="analytics-axis-label" x="${L - 8}" y="${ty + 3}" text-anchor="end">${fmt(tick)}</text>`;
        }).join('');

        const points = (/** @type {string} */ key) => buckets
            .map((bucket, i) => `${x(i)},${y(Number(bucket[key] || 0))}`)
            .join(' ');
        const markers = (/** @type {string} */ key, /** @type {string} */ seriesClass) => buckets
            .map((bucket, i) => {
                const net = Number(bucket.in || 0) - Number(bucket.out || 0);
                const title = `${escapeHtml(bucket.title)}: Stock In ${fmt(bucket.in)} pcs` +
                    ` · Stock Out ${fmt(bucket.out)} pcs · Net ${net >= 0 ? '+' : '−'}${fmt(Math.abs(net))} pcs`;
                return `<circle class="analytics-marker ${seriesClass}" cx="${x(i)}" cy="${y(Number(bucket[key] || 0))}" r="${buckets.length > 20 ? 3 : 4}"><title>${title}</title></circle>`;
            })
            .join('');
        const labels = buckets
            .map((bucket, i) => `<text class="analytics-axis-label" x="${x(i)}" y="${H - 8}" text-anchor="middle">${escapeHtml(bucket.label)}</text>`)
            .join('');

        chart.innerHTML = `<svg class="analytics-svg" viewBox="0 0 ${W} ${H}" role="img" aria-label="${escapeHtml(period.title)}">`
            + `<title>${escapeHtml(period.title)}: Stock In ${fmt(period.total_in)} pcs, Stock Out ${fmt(period.total_out)} pcs (${scaleMode} scale)</title>`
            + grid
            + (buckets.length ? `<polygon class="analytics-area" points="${L},${base} ${points('in')} ${L + plotW},${base}" />` : '')
            + `<line class="analytics-axis" x1="${L}" y1="${base}" x2="${L + plotW}" y2="${base}" />`
            + (buckets.length ? `<polyline class="analytics-line series-in" points="${points('in')}">`
                + `<title>Stock In</title></polyline>` : '')
            + (buckets.length ? `<polyline class="analytics-line series-out" points="${points('out')}">`
                + `<title>Stock Out</title></polyline>` : '')
            + markers('in', 'series-in')
            + markers('out', 'series-out')
            + labels
            + '</svg>';
    };

    const syncScaleButtons = () => {
        document.querySelectorAll('[data-analytics-scale]').forEach((btn) => {
            const active = btn.getAttribute('data-analytics-scale') === scaleMode;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', String(active));
        });
    };

    const render = (/** @type {string} */ key) => {
        const period = periods[key];
        if (!period) return;
        currentKey = key;

        document.querySelectorAll('[data-analytics-period]').forEach((btn) => {
            const active = btn.getAttribute('data-analytics-period') === key;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', String(active));
        });

        setText('analyticsChartTitle', period.title);
        setText('analyticsChartSub', period.subtitle);
        setText('reportStockInLabel', `Stock In · ${period.period_label}`);
        setText('reportStockOutLabel', `Stock Out · ${period.period_label}`);
        setText('reportStockInValue', fmt(period.total_in));
        setText('reportStockOutValue', fmt(period.total_out));
        const [inSub, outSub] = SUBS[key] || SUBS.monthly;
        setText('reportStockInSub', inSub);
        setText('reportStockOutSub', outSub);

        chart.classList.toggle('is-daily', key === 'daily');
        // The container starts as the server-rendered bar chart (fixed
        // height, flex) — drop that sizing once the SVG takes over, or the
        // line chart's top (e.g. a bulk-receive spike) gets clipped.
        chart.classList.add('is-line-chart');
        renderChart(period);
    };

    document.querySelectorAll('[data-analytics-period]').forEach((btn) => {
        btn.addEventListener('click', () => render(btn.getAttribute('data-analytics-period') || 'monthly'));
    });
    document.querySelectorAll('[data-analytics-scale]').forEach((btn) => {
        btn.addEventListener('click', () => {
            scaleMode = btn.getAttribute('data-analytics-scale') === 'log' ? 'log' : 'linear';
            syncScaleButtons();
            render(currentKey);
        });
    });

    // Replace the server-rendered fallback bars with the line chart.
    syncScaleButtons();
    render('monthly');
}
