/**
 * @file global-search.js
 * @description System-wide live search in the topbar: products, suppliers,
 * and purchase orders from /api/search, with keyboard navigation.
 * Selecting a result jumps to its page and highlights the row.
 */

function highlightRow(selector) {
    const row = document.querySelector(selector);
    if (!row) return;
    row.scrollIntoView({ behavior: 'smooth', block: 'center' });
    row.classList.add('search-highlight');
    window.setTimeout(() => row.classList.remove('search-highlight'), 2400);
}

function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = value ?? '';
    return div.innerHTML;
}

export function initGlobalSearch() {
    const input = /** @type {HTMLInputElement|null} */ (document.getElementById('globalSearchInput'));
    const results = document.getElementById('globalSearchResults');
    const box = document.getElementById('globalSearchBox');
    const toggle = document.getElementById('globalSearchToggle');
    if (!input || !results || !box) return;

    let timer = null;
    /** @type {Array<Record<string, any>>} */
    let items = [];
    let activeIndex = -1;

    const hide = () => {
        results.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        activeIndex = -1;
    };

    const activate = (/** @type {Record<string, any>} */ item) => {
        hide();
        box.classList.remove('is-open');
        if (item.kind === 'product') {
            window.showPage?.('products');
            const search = /** @type {HTMLInputElement|null} */ (document.getElementById('productSearchInput'));
            if (search) {
                search.value = item.sku;
                window.filterProductsTable?.();
            }
            highlightRow(`#productsTable tr[data-sku="${CSS.escape(item.sku)}"]`);
        } else if (item.kind === 'supplier') {
            window.showPage?.('suppliers');
            highlightRow(`#suppliersTable tr[data-supplier-name="${CSS.escape(item.name)}"]`);
        } else if (item.kind === 'order') {
            window.showPage?.('purchase-orders');
            highlightRow(`tr[data-order-id="${CSS.escape(item.id)}"]`);
        }
    };

    const render = (/** @type {any} */ data) => {
        items = [];
        const group = (/** @type {string} */ label, /** @type {Array<any>} */ list, /** @type {string} */ kind) => {
            if (!list.length) return '';
            let html = `<p class="search-results-label">${escapeHtml(label)}</p>`;
            list.forEach((entry) => {
                const index = items.length;
                items.push({ kind, ...entry });
                const meta = kind === 'product'
                    ? `${entry.sku} · ${entry.category} · ${Number(entry.quantity).toLocaleString()} pcs`
                    : kind === 'supplier'
                        ? (entry.email || '')
                        : `${entry.sku || ''} · ${entry.supplier_name || ''} · ${entry.status || ''}`;
                html += `<button type="button" class="search-result-item" role="option" data-index="${index}">`
                    + `<span class="search-result-main"><strong>${escapeHtml(entry.name || entry.product_name || entry.id)}</strong>`
                    + `<small>${escapeHtml(meta)}</small></span>`
                    + `<i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>`;
            });
            return html;
        };

        const html = group('Products', data.products || [], 'product')
            + group('Suppliers', data.suppliers || [], 'supplier')
            + group('Purchase orders', data.purchase_orders || [], 'order');

        results.innerHTML = html || '<p class="search-results-empty">No matches found.</p>';
        results.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        activeIndex = -1;
    };

    const markActive = () => {
        results.querySelectorAll('.search-result-item').forEach((el, i) => {
            el.classList.toggle('is-active', i === activeIndex);
        });
    };

    input.addEventListener('input', () => {
        if (timer) window.clearTimeout(timer);
        const q = input.value.trim();
        if (q.length < 1) {
            hide();
            return;
        }
        timer = window.setTimeout(async () => {
            try {
                const res = await fetch(`/api/search?q=${encodeURIComponent(q)}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!res.ok) return;
                render(await res.json());
            } catch {
                hide();
            }
        }, 180);
    });

    input.addEventListener('keydown', (event) => {
        if (results.hidden) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (!items.length) return;
            activeIndex = event.key === 'ArrowDown'
                ? Math.min(activeIndex + 1, items.length - 1)
                : Math.max(activeIndex - 1, 0);
            markActive();
        } else if (event.key === 'Enter') {
            event.preventDefault();
            const item = items[activeIndex] || items[0];
            if (item) activate(item);
        } else if (event.key === 'Escape') {
            hide();
        }
    });

    results.addEventListener('mousedown', (event) => {
        const btn = /** @type {HTMLElement|null} */ (/** @type {any} */ (event.target).closest?.('[data-index]'));
        if (!btn) return;
        event.preventDefault();
        const item = items[Number(btn.dataset.index)];
        if (item) activate(item);
    });

    document.addEventListener('click', (event) => {
        if (!box.contains(/** @type {Node} */ (event.target))) hide();
    });

    toggle?.addEventListener('click', () => {
        const open = box.classList.toggle('is-open');
        toggle.setAttribute('aria-expanded', String(open));
        if (open) input.focus();
        else hide();
    });
}
