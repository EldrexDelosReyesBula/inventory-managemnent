/**
 * @file analytics-periods.js
 * @description Reports period switcher (daily / weekly / monthly / yearly).
 * Monthly is the server-rendered default; switching re-renders the chart
 * bars and KPI totals from the embedded #analyticsData datasets, so each
 * day/week gets its own bar instead of accumulating into the current month.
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

    const setText = (/** @type {string} */ id, /** @type {string} */ value) => {
        const el = document.getElementById(id);
        if (el) el.textContent = value;
    };
    const fmt = (/** @type {number} */ n) => Number(n || 0).toLocaleString();

    const render = (/** @type {string} */ key) => {
        const period = periods[key];
        if (!period) return;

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
        const max = Math.max(1, Number(period.max || 1));
        chart.innerHTML = (period.buckets || []).map((/** @type {any} */ bucket) => {
            const inHeight = bucket.in > 0 ? Math.max(6, Math.round((bucket.in / max) * 100)) : 0;
            const outHeight = bucket.out > 0 ? Math.max(6, Math.round((bucket.out / max) * 100)) : 0;
            const title = escapeHtml(bucket.title);
            return '<div class="chart-col">'
                + '<div class="bars-group">'
                + `<div class="chart-bar in" style="height: ${inHeight}%;" title="${title}: Stock In ${fmt(bucket.in)} pcs"></div>`
                + `<div class="chart-bar out" style="height: ${outHeight}%;" title="${title}: Stock Out ${fmt(bucket.out)} pcs"></div>`
                + '</div>'
                + `<span class="col-label">${escapeHtml(bucket.label)}</span>`
                + '</div>';
        }).join('');
    };

    document.querySelectorAll('[data-analytics-period]').forEach((btn) => {
        btn.addEventListener('click', () => render(btn.getAttribute('data-analytics-period') || 'monthly'));
    });
}
