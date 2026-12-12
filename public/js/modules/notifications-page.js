/**
 * @file notifications-page.js
 * @description Dedicated Notifications page: ICS IMS local alerts (via
 * /api/notifications), with filters and mark-read actions.
 *
 * Privacy boundary: this app may PUSH stock alerts to a member's OnePass
 * account (notification.send, server-side), but it must never READ the
 * member's OnePass inbox — other apps' and OnePass system/security
 * notifications are not visible to ICS IMS. There is deliberately no
 * inbox tab or proxy here.
 */

const state = {
    filter: 'all',
    /** @type {Array<any>} */
    local: [],
};

/** Icon classes that exist in the bundled free FontAwesome CSS. */
const TYPE_ICONS = {
    critical_stock: ['fa-triangle-exclamation', 'danger'],
    low_stock: ['fa-triangle-exclamation', 'warning'],
    approaching_low_stock: ['fa-clock', 'warning'],
    stock_in: ['fa-arrow-down', 'success'],
    stock_out: ['fa-arrow-up', 'info'],
    daily_digest: ['fa-calendar-day', 'warning'],
    auto_reorder: ['fa-clipboard-list', 'info'],
    stale_stock: ['fa-box-open', 'warning'],
};

function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = value ?? '';
    return div.innerHTML;
}

function relativeTime(iso) {
    if (!iso) return '';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '';
    const diff = Math.round((date.getTime() - Date.now()) / 1000);
    const rtf = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });
    const abs = Math.abs(diff);
    if (abs < 60) return 'Just now';
    if (abs < 3600) return rtf.format(-Math.round(abs / 60), 'minute');
    if (abs < 86400) return rtf.format(-Math.round(abs / 3600), 'hour');
    return rtf.format(-Math.round(abs / 86400), 'day');
}

function iconFor(item) {
    if (item.icon && item.colour) return [item.icon, item.colour];
    return TYPE_ICONS[item.type] || ['fa-bell', 'info'];
}

function syncBadges(unread) {
    const display = unread > 9 ? '9+' : String(unread);
    const badge = document.getElementById('notifBadge');
    if (badge) {
        badge.textContent = display;
        badge.hidden = unread <= 0;
    }
    const navBadge = document.getElementById('navNotifBadge');
    if (navBadge) {
        navBadge.textContent = display;
        navBadge.hidden = unread <= 0;
    }
}

function itemHtml(item) {
    const [icon, colour] = iconFor(item);
    const unread = !item.read_at;
    const markButton = item.id && unread
        ? `<button type="button" class="notif-mark-read" data-mark-read="local" data-id="${escapeHtml(item.id)}">Mark read</button>`
        : '';
    const action = item.action_url
        ? `<a class="notif-action-link" href="${escapeHtml(item.action_url)}" target="_blank" rel="noopener noreferrer">${escapeHtml(item.action_label || 'Open')}</a>`
        : '';

    return `<div class="notif-page-item ${unread ? 'is-unread' : ''}">`
        + `<span class="notif-icon ${escapeHtml(colour)}" aria-hidden="true"><i class="fa-solid ${escapeHtml(icon)}"></i></span>`
        + `<span class="notif-content"><p class="notif-title">${escapeHtml(item.title)}</p>`
        + (item.body ? `<p class="notif-body">${escapeHtml(item.body)}</p>` : '')
        + `<p class="notif-time">${escapeHtml(relativeTime(item.time))}</p></span>`
        + `<span class="notif-item-actions">${action}${markButton}</span>`
        + `</div>`;
}

function matchesFilter(item) {
    switch (state.filter) {
        case 'unread': return !item.read_at;
        case 'critical': return item.type === 'critical_stock';
        case 'low': return item.type === 'low_stock' || item.type === 'approaching_low_stock';
        case 'movement': return item.type === 'stock_in' || item.type === 'stock_out';
        case 'system': return ['daily_digest', 'auto_reorder', 'stale_stock'].includes(item.type);
        default: return true;
    }
}

function renderLocal() {
    const list = document.getElementById('localNotifList');
    if (!list) return;
    const visible = state.local.filter(matchesFilter);
    list.innerHTML = visible.length
        ? visible.map((item) => itemHtml(item)).join('')
        : '<div class="notif-empty"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>Nothing here yet.</span></div>';
}

async function loadLocal() {
    const list = document.getElementById('localNotifList');
    try {
        const res = await fetch('/api/notifications?limit=100', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const data = await res.json();
        state.local = data.notifications || [];
        syncBadges(data.unread || 0);
        renderLocal();
    } catch {
        if (list) list.innerHTML = '<div class="notif-empty"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>Could not load alerts.</span></div>';
    }
}

async function markAllRead() {
    const unreadIds = state.local.filter((i) => i.id && !i.read_at).map((i) => i.id);
    await Promise.all(unreadIds.map((id) => fetch(`/api/notifications/${encodeURIComponent(id)}/read`, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
    }).catch(() => null)));
    await loadLocal();
}

export function loadNotificationsPage() {
    loadLocal();
}

export function initNotificationsPage() {
    window.loadNotificationsPage = loadNotificationsPage;

    document.querySelectorAll('[data-notif-filter]').forEach((chip) => {
        chip.addEventListener('click', () => {
            state.filter = chip.dataset.notifFilter || 'all';
            document.querySelectorAll('[data-notif-filter]').forEach((el) => el.classList.toggle('is-active', el === chip));
            renderLocal();
        });
    });

    document.getElementById('notifMarkAllBtn')?.addEventListener('click', markAllRead);

    document.getElementById('notifications')?.addEventListener('click', async (event) => {
        const btn = /** @type {HTMLElement|null} */ (/** @type {any} */ (event.target).closest?.('[data-mark-read]'));
        if (!btn) return;
        const id = btn.dataset.id;
        if (!id) return;
        btn.setAttribute('disabled', 'true');
        try {
            await fetch(`/api/notifications/${encodeURIComponent(id)}/read`, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            });
        } catch {
            btn.removeAttribute('disabled');
            return;
        }
        loadLocal();
    });
}
