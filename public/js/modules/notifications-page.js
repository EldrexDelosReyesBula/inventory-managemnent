/**
 * @file notifications-page.js
 * @description Dedicated Notifications page: the member's OnePass inbox
 * (via the server-side /api/onepass/notifications proxy) and Stockroom
 * alerts (via /api/notifications), with filters and mark-read actions.
 */

const state = {
    tab: 'onepass',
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

function setCount(id, value) {
    const el = document.getElementById(id);
    if (!el) return;
    el.textContent = value > 9 ? '9+' : String(value);
    el.hidden = !value;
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

function itemHtml(item, kind) {
    const [icon, colour] = iconFor(item);
    const unread = !item.read_at;
    const markButton = item.id && unread
        ? `<button type="button" class="notif-mark-read" data-mark-read="${kind}" data-id="${escapeHtml(item.id)}">Mark read</button>`
        : '';
    const action = item.action_url
        ? `<a class="notif-action-link" href="${escapeHtml(item.action_url)}" target="_blank" rel="noopener noreferrer">${escapeHtml(item.action_label || 'Open')}</a>`
        : '';
    const source = kind === 'onepass' && item.source_app ? `<span class="notif-source">${escapeHtml(item.source_app)}</span>` : '';

    return `<div class="notif-page-item ${unread ? 'is-unread' : ''}">`
        + `<span class="notif-icon ${escapeHtml(colour)}" aria-hidden="true"><i class="fa-solid ${escapeHtml(icon)}"></i></span>`
        + `<span class="notif-content"><p class="notif-title">${escapeHtml(item.title)}</p>`
        + (item.body ? `<p class="notif-body">${escapeHtml(item.body)}</p>` : '')
        + `<p class="notif-time">${escapeHtml(relativeTime(item.time))} ${source}</p></span>`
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
        ? visible.map((item) => itemHtml(item, 'local')).join('')
        : '<div class="notif-empty"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>Nothing here yet.</span></div>';
}

async function loadLocal() {
    const list = document.getElementById('localNotifList');
    try {
        const res = await fetch('/api/notifications?limit=100', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const data = await res.json();
        state.local = data.notifications || [];
        setCount('localNotifCount', data.unread || 0);
        syncBadges(data.unread || 0);
        renderLocal();
    } catch {
        if (list) list.innerHTML = '<div class="notif-empty"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>Could not load alerts.</span></div>';
    }
}

async function loadOnePass() {
    const list = document.getElementById('onepassNotifList');
    const note = document.getElementById('onepassNotifNote');
    try {
        const res = await fetch('/api/onepass/notifications?per_page=50', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const data = await res.json();

        if (!data.configured) {
            if (list) list.innerHTML = '<div class="notif-empty"><i class="fa-solid fa-inbox" aria-hidden="true"></i><span>Your OnePass inbox is not available for this session. Stockroom alerts are on the other tab.</span></div>';
            setCount('onepassNotifCount', 0);
            return;
        }

        const items = data.notifications || [];
        setCount('onepassNotifCount', data.unread || 0);
        if (note) {
            note.textContent = data.error
                ? 'OnePass could not be reached right now — showing Stockroom alerts below may help.'
                : `${data.unread || 0} unread in your OnePass inbox · delivered to your verified OnePass account.`;
        }
        if (list) {
            list.innerHTML = items.length
                ? items.map((item) => itemHtml(item, 'onepass')).join('')
                : '<div class="notif-empty"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>Your OnePass inbox is empty.</span></div>';
        }
    } catch {
        if (list) list.innerHTML = '<div class="notif-empty"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>Could not load your OnePass inbox.</span></div>';
    }
}

async function markAllRead() {
    if (state.tab === 'onepass') {
        const unreadIds = [];
        document.querySelectorAll('#onepassNotifList [data-mark-read="onepass"]').forEach((btn) => unreadIds.push(btn.dataset.id));
        await Promise.all(unreadIds.map((id) => fetch(`/api/onepass/notifications/${encodeURIComponent(id)}/read`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
        }).catch(() => null)));
        await loadOnePass();
    } else {
        const unreadIds = state.local.filter((i) => i.id && !i.read_at).map((i) => i.id);
        await Promise.all(unreadIds.map((id) => fetch(`/api/notifications/${encodeURIComponent(id)}/read`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
        }).catch(() => null)));
        await loadLocal();
    }
}

export function loadNotificationsPage() {
    if (state.tab === 'onepass') loadOnePass();
    else loadLocal();
}

export function initNotificationsPage() {
    window.loadNotificationsPage = loadNotificationsPage;

    document.querySelectorAll('[data-notif-tab]').forEach((tab) => {
        tab.addEventListener('click', () => {
            state.tab = tab.dataset.notifTab || 'onepass';
            document.querySelectorAll('[data-notif-tab]').forEach((el) => {
                const active = el === tab;
                el.classList.toggle('is-active', active);
                el.setAttribute('aria-selected', String(active));
            });
            document.getElementById('onepassNotifPane')?.toggleAttribute('hidden', state.tab !== 'onepass');
            document.getElementById('localNotifPane')?.toggleAttribute('hidden', state.tab !== 'local' && state.tab !== 'alerts');
            loadNotificationsPage();
        });
    });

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
        const kind = btn.dataset.markRead;
        const id = btn.dataset.id;
        if (!id) return;
        btn.setAttribute('disabled', 'true');
        const url = kind === 'onepass' ? `/api/onepass/notifications/${encodeURIComponent(id)}/read` : `/api/notifications/${encodeURIComponent(id)}/read`;
        try {
            await fetch(url, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            });
        } catch {
            btn.removeAttribute('disabled');
            return;
        }
        if (kind === 'onepass') loadOnePass();
        else loadLocal();
    });
}
