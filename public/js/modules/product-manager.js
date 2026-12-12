/**
 * @file product-manager.js
 * @description Nagbibigay ng interactive search filter, barcode scanning,
 * at modal lifecycle para sa Product Catalog.
 *
 * KAILAN ITO GINAGAMIT:
 * - Sa tuwing nagta-type sa product search bar o nagpapalit ng category filter.
 * - Kapag pinipindot ang 'Edit' button sa Products table para mag-pop up ang modal dialog.
 */

/**
 * Filter ng table rows base sa search keyword (Pangalan o SKU) at category.
 *
 * @returns {void}
 */
export function filterProductsTable() {
    const searchInput = /** @type {HTMLInputElement|null} */ (document.getElementById('productSearchInput'));
    const categorySelect = /** @type {HTMLSelectElement|null} */ (document.getElementById('productCategoryFilter'));
    const rows = document.querySelectorAll('#productsTable tbody tr.product-row');

    const query = (searchInput?.value || '').toLowerCase().trim();
    const selectedCategory = (categorySelect?.value || 'ALL').toUpperCase();

    let visibleCount = 0;

    rows.forEach((row) => {
        const name = (row.getAttribute('data-name') || '').toLowerCase();
        const sku = (row.getAttribute('data-sku') || '').toLowerCase();
        const category = (row.getAttribute('data-category') || '').toUpperCase();

        const matchesQuery = !query || name.includes(query) || sku.includes(query);
        const matchesCategory = selectedCategory === 'ALL' || category === selectedCategory;

        if (matchesQuery && matchesCategory) {
            /** @type {HTMLElement} */ (row).style.display = '';
            visibleCount++;
        } else {
            /** @type {HTMLElement} */ (row).style.display = 'none';
        }
    });

    const emptyRow = document.getElementById('productsEmptyFilterRow');
    if (emptyRow) {
        emptyRow.style.display = visibleCount === 0 ? '' : 'none';
    }
}

function createSku() {
    const bytes = new Uint8Array(6);
    if (window.crypto?.getRandomValues) {
        window.crypto.getRandomValues(bytes);
    } else {
        bytes.forEach((_, index) => { bytes[index] = Math.floor(Math.random() * 256); });
    }

    return `SKU-${Array.from(bytes, (value) => value.toString(16).padStart(2, '0')).join('').toUpperCase()}`;
}

function drawBarcode(svg, value, status) {
    const sku = value.trim();
    if (!sku) {
        svg?.replaceChildren();
        if (status) status.textContent = 'A unique SKU will be assigned when this product is saved.';
        return false;
    }
    if (!svg || typeof window.JsBarcode !== 'function') {
        if (status) status.textContent = 'Barcode preview could not load. The SKU can still be saved.';
        return false;
    }

    try {
        window.JsBarcode(svg, sku, { format: 'CODE128', lineColor: '#20242c', width: 1.45, height: 48, displayValue: false, margin: 0 });
        if (status) status.textContent = 'Code 128 barcode generated from this SKU.';
        return true;
    } catch {
        svg.replaceChildren();
        if (status) status.textContent = 'Use letters and numbers in the SKU to generate a barcode.';
        return false;
    }
}

function initBarcodeAutomation() {
    const skuInput = /** @type {HTMLInputElement|null} */ (document.getElementById('prodSku'));
    const preview = document.getElementById('newProductBarcode');
    const previewStatus = document.getElementById('newProductBarcodeStatus');
    const generateButton = document.getElementById('generateSkuBtn');

    if (skuInput) {
        if (!skuInput.value.trim()) skuInput.value = createSku();
        drawBarcode(preview, skuInput.value, previewStatus);
        skuInput.addEventListener('input', () => drawBarcode(preview, skuInput.value, previewStatus));
        generateButton?.addEventListener('click', () => {
            skuInput.value = createSku();
            drawBarcode(preview, skuInput.value, previewStatus);
            skuInput.focus();
            skuInput.select();
        });
    }

    const dialog = /** @type {HTMLDialogElement|null} */ (document.getElementById('barcodeDialog'));
    const labelSvg = document.getElementById('barcodeLabelSvg');
    const productName = document.getElementById('barcodeProductName');
    const productSku = document.getElementById('barcodeLabelSku');
    let lastTrigger = null;

    document.querySelectorAll('[data-print-barcode]').forEach((button) => {
        button.addEventListener('click', () => {
            const sku = button.getAttribute('data-sku') || '';
            if (!dialog || !drawBarcode(labelSvg, sku, null)) return;
            lastTrigger = /** @type {HTMLElement} */ (button);
            if (productName) productName.textContent = button.getAttribute('data-name') || 'Product';
            if (productSku) productSku.textContent = sku;
            dialog.showModal();
        });
    });

    const closeDialog = () => {
        if (dialog?.open) dialog.close();
        lastTrigger?.focus();
    };
    document.getElementById('closeBarcodeDialog')?.addEventListener('click', closeDialog);
    document.getElementById('cancelBarcodeDialog')?.addEventListener('click', closeDialog);
    document.getElementById('printBarcodeBtn')?.addEventListener('click', () => window.print());
    dialog?.addEventListener('click', (event) => {
        if (event.target === dialog) closeDialog();
    });

    const stockScanners = [
        ['stockInBarcodeScan', 'stockInSku', 'stockInQty', 'stockInScanStatus'],
        ['stockInPageBarcodeScan', 'stockInPageSku', 'stockInPageQty', 'stockInPageScanStatus'],
        ['stockOutBarcodeScan', 'stockOutSku', 'stockOutQty', 'stockOutScanStatus'],
    ];
    stockScanners.forEach(([scannerId, selectId, quantityId, statusId]) => {
        const scanner = /** @type {HTMLInputElement|null} */ (document.getElementById(scannerId));
        const select = /** @type {HTMLSelectElement|null} */ (document.getElementById(selectId));
        const status = document.getElementById(statusId);
        if (!scanner || !select) return;

        const wrap = /** @type {HTMLElement} */ (scanner.closest('.form-group') || scanner.parentElement);
        wrap.classList.add('sku-live-wrap');
        const box = document.createElement('div');
        box.className = 'sku-live-results';
        box.hidden = true;
        wrap.appendChild(box);

        /** @type {Array<any>} */
        let items = [];
        let activeIndex = -1;
        let timer = null;

        const choose = (/** @type {any} */ product) => {
            if (!product) return;
            scanner.value = product.sku;
            select.value = product.sku;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            if (status) {
                status.textContent = `Selected ${product.sku} — ${product.name} (${Number(product.quantity).toLocaleString()} pcs)`;
                status.classList.remove('is-error');
            }
            box.hidden = true;
            document.getElementById(quantityId)?.focus();
        };

        const markActive = () => {
            box.querySelectorAll('.sku-live-item').forEach((el, i) => {
                el.classList.toggle('is-active', i === activeIndex);
            });
        };

        const renderItems = (/** @type {Array<any>} */ list) => {
            items = list;
            activeIndex = -1;
            if (!list.length) {
                box.hidden = true;
                box.innerHTML = '';
                return;
            }
            box.innerHTML = list.map((p, i) => `<button type="button" class="sku-live-item" data-index="${i}">`
                + `<span><strong></strong><small></small></span>`
                + `<span class="sku-live-qty"></span></button>`).join('');
            box.querySelectorAll('.sku-live-item').forEach((el, i) => {
                const strong = el.querySelector('strong');
                const small = el.querySelector('small');
                const qty = el.querySelector('.sku-live-qty');
                if (strong) strong.textContent = list[i].name;
                if (small) small.textContent = `${list[i].sku} · ${list[i].category || ''}`;
                if (qty) qty.textContent = `${Number(list[i].quantity).toLocaleString()} pcs`;
            });
            box.hidden = false;
        };

        scanner.addEventListener('focus', () => {
            if (scanner.value.trim()) scanner.dispatchEvent(new Event('input', { bubbles: true }));
        });

        scanner.addEventListener('input', () => {
            if (timer) window.clearTimeout(timer);
            const q = scanner.value.trim();
            if (q.length < 1) {
                box.hidden = true;
                return;
            }
            timer = window.setTimeout(async () => {
                try {
                    const res = await fetch(`/api/search?type=products&q=${encodeURIComponent(q)}`, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    renderItems(data.products || []);
                } catch {
                    box.hidden = true;
                }
            }, 180);
        });

        box.addEventListener('mousedown', (event) => {
            const btn = /** @type {HTMLElement|null} */ (/** @type {any} */ (event.target).closest?.('[data-index]'));
            if (!btn) return;
            event.preventDefault();
            choose(items[Number(btn.dataset.index)]);
        });

        scanner.addEventListener('keydown', (event) => {
            if (!box.hidden && items.length) {
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    activeIndex = event.key === 'ArrowDown'
                        ? Math.min(activeIndex + 1, items.length - 1)
                        : Math.max(activeIndex - 1, 0);
                    markActive();
                    return;
                }
                if (event.key === 'Enter') {
                    event.preventDefault();
                    choose(items[activeIndex] || items[0]);
                    return;
                }
                if (event.key === 'Escape') {
                    box.hidden = true;
                    return;
                }
            }
            if (event.key !== 'Enter') return;
            event.preventDefault();
            const code = scanner.value.trim().toLocaleLowerCase();
            const option = Array.from(select.options).find((item) => item.value.toLocaleLowerCase() === code);
            status?.classList.remove('is-error');
            if (!code || !option) {
                if (status) {
                    status.textContent = code ? 'No product matches that barcode.' : 'Scan a product SKU first.';
                    status.classList.add('is-error');
                }
                return;
            }
            select.value = option.value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            if (status) status.textContent = `Selected ${option.textContent?.trim() || option.value}`;
            document.getElementById(quantityId)?.focus();
        });

        scanner.addEventListener('blur', () => window.setTimeout(() => { box.hidden = true; }, 180));
    });

    const pagePurchaseOrder = /** @type {HTMLSelectElement|null} */ (document.getElementById('stockInPagePurchaseOrder'));
    const pageProduct = /** @type {HTMLSelectElement|null} */ (document.getElementById('stockInPageSku'));
    const pageQuantity = /** @type {HTMLInputElement|null} */ (document.getElementById('stockInPageQty'));
    const pageNotes = /** @type {HTMLTextAreaElement|null} */ (document.getElementById('stockInPageNotes'));
    pagePurchaseOrder?.addEventListener('change', () => {
        const order = pagePurchaseOrder.selectedOptions[0];
        if (!order?.value) return;
        if (pageProduct) pageProduct.value = order.dataset.sku || '';
        if (pageQuantity) pageQuantity.value = order.dataset.remaining || '';
        if (pageNotes) pageNotes.value = `Purchase order ${order.value}`;
    });
    pageProduct?.addEventListener('change', () => {
        const order = pagePurchaseOrder?.selectedOptions[0];
        if (order?.value && order.dataset.sku !== pageProduct.value && pagePurchaseOrder) {
            pagePurchaseOrder.value = '';
        }
    });
}

async function exportVisibleProducts() {
    const table = document.getElementById('productsTable');
    const button = /** @type {HTMLButtonElement|null} */ (document.getElementById('exportProductsBtn'));
    if (!table || !button) return;

    const skus = Array.from(table.querySelectorAll('tbody tr.product-row'))
        .filter((row) => /** @type {HTMLElement} */ (row).style.display !== 'none')
        .map((row) => /** @type {HTMLElement} */ (row).dataset.sku)
        .filter(Boolean);

    const original = button.innerHTML;
    button.disabled = true;
    button.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Generating…';

    try {
        const response = await fetch('/products/export.xlsx', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ skus }),
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);

        const blob = await response.blob();
        const disposition = response.headers.get('Content-Disposition') || '';
        const match = disposition.match(/filename="([^"]+)"/);
        const url = URL.createObjectURL(blob);
        const anchor = document.createElement('a');
        anchor.href = url;
        anchor.download = match?.[1] || `ics-ims-products-${new Date().toISOString().slice(0, 10)}.xlsx`;
        document.body.appendChild(anchor);
        anchor.click();
        anchor.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (error) {
        console.warn('[products] Spreadsheet export failed:', error);
    } finally {
        button.disabled = false;
        button.innerHTML = original;
    }
}

/**
 * Buksan at punan ang Edit Product modal dialog gamit ang kasalukuyang datos ng produkto.
 *
 * @param {Object} product - Attribute details ng produkto
 * @param {number|string} product.id
 * @param {string} product.name
 * @param {string} product.sku
 * @param {string} product.category
 * @param {number|string|null} [product.supplier_id]
 * @param {string} [product.location]
 * @param {number|string} product.quantity
 * @param {number|string} product.reorder_point
 * @param {number|string} product.price
 * @returns {void}
 */
export function openEditProductModal(product) {
    const modal = document.getElementById('editProductModal');
    const form = /** @type {HTMLFormElement|null} */ (document.getElementById('editProductForm'));

    if (!modal || !form) return;

    form.action = `/products/${product.id}`;

    const setVal = (id, val) => {
        const input = /** @type {HTMLInputElement|HTMLSelectElement|null} */ (document.getElementById(id));
        if (input) input.value = val ?? '';
    };

    setVal('editProdName', product.name);
    setVal('editProdSku', product.sku);
    setVal('editProdCategory', product.category);
    setVal('editProdSupplier', product.supplier_id ?? '');
    setVal('editProdLocation', product.location || '');
    setVal('editProdQty', product.quantity);
    setVal('editProdReorderPoint', product.reorder_point);
    setVal('editProdPrice', product.price);
    const customReorderPoint = /** @type {HTMLInputElement|null} */ (document.getElementById('editProdCustomReorderPoint'));
    const reorderPointInput = /** @type {HTMLInputElement|null} */ (document.getElementById('editProdReorderPoint'));
    if (customReorderPoint) customReorderPoint.checked = Boolean(product.reorder_point_custom);
    if (reorderPointInput) reorderPointInput.disabled = !customReorderPoint?.checked;

    modal.classList.add('show');
}

/**
 * Isara ang Edit Product modal dialog.
 *
 * @returns {void}
 */
export function closeEditProductModal() {
    const modal = document.getElementById('editProductModal');
    if (modal) {
        modal.classList.remove('show');
    }
}

/**
 * Open the Edit Category modal (Inventory > Management).
 *
 * @param {{id: string, name: string, default_location: string|null, reorder_point: number|string|null}} category
 * @returns {void}
 */
export function openEditCategoryModal(category) {
    const modal = document.getElementById('editCategoryModal');
    const form = /** @type {HTMLFormElement|null} */ (document.getElementById('editCategoryForm'));

    if (!modal || !form) return;

    form.action = `/inventory/categories/${category.id}`;

    const setVal = (/** @type {string} */ id, /** @type {string|number|null} */ val) => {
        const input = /** @type {HTMLInputElement|null} */ (document.getElementById(id));
        if (input) input.value = val ?? '';
    };

    setVal('editCategoryName', category.name);
    setVal('editCategoryLocation', category.default_location);
    setVal('editCategoryReorderPoint', category.reorder_point);

    modal.classList.add('show');
}

/**
 * Close the Edit Category modal dialog.
 *
 * @returns {void}
 */
export function closeEditCategoryModal() {
    const modal = document.getElementById('editCategoryModal');
    if (modal) {
        modal.classList.remove('show');
    }
}

/**
 * Simulan ang event listeners para sa search, filter, at modal backdrop clicks.
 *
 * @returns {void}
 */
export function initProductManager() {
    const searchInput = document.getElementById('productSearchInput');
    const categorySelect = document.getElementById('productCategoryFilter');

    if (searchInput) {
        searchInput.addEventListener('input', filterProductsTable);
    }
    if (categorySelect) {
        categorySelect.addEventListener('change', filterProductsTable);
    }

    const customReorderPoint = document.getElementById('editProdCustomReorderPoint');
    const reorderPointInput = /** @type {HTMLInputElement|null} */ (document.getElementById('editProdReorderPoint'));
    customReorderPoint?.addEventListener('change', () => {
        if (reorderPointInput) reorderPointInput.disabled = !customReorderPoint.checked;
    });
    document.getElementById('exportProductsBtn')?.addEventListener('click', exportVisibleProducts);

    // Add Product: choosing a managed category prefills its default location.
    const prodCategory = /** @type {HTMLSelectElement|null} */ (document.getElementById('prodCategory'));
    const prodLocation = /** @type {HTMLInputElement|null} */ (document.getElementById('prodLocation'));
    prodCategory?.addEventListener('change', () => {
        const defaultLocation = prodCategory.selectedOptions?.[0]?.dataset?.defaultLocation || '';
        if (prodLocation && defaultLocation) prodLocation.value = defaultLocation;
    });

    initBarcodeAutomation();

    // Modal background click dismissal: kapag nag-click sa labas ng card, isara
    const modal = document.getElementById('editProductModal');
    if (modal) {
        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                closeEditProductModal();
            }
        });
    }

    const categoryModal = document.getElementById('editCategoryModal');
    if (categoryModal) {
        categoryModal.addEventListener('click', (event) => {
            if (event.target === categoryModal) {
                closeEditCategoryModal();
            }
        });
    }
}
