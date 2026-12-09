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
        scanner.addEventListener('keydown', (event) => {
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

function exportVisibleProducts() {
    const table = document.getElementById('productsTable');
    if (!table) return;
    const rows = Array.from(table.querySelectorAll('tbody tr.product-row'))
        .filter((row) => /** @type {HTMLElement} */ (row).style.display !== 'none');
    const header = Array.from(table.querySelectorAll('thead th')).slice(0, 7).map((cell) => cell.textContent.trim());
    const records = [header, ...rows.map((row) => Array.from(row.querySelectorAll('td')).slice(0, 7).map((cell) => cell.textContent.trim()))];
    const csv = records.map((record) => record.map((rawValue) => {
        const value = /^[\s]*[=+@\-]/.test(rawValue) ? `'${rawValue}` : rawValue;
        return `"${value.replaceAll('"', '""')}"`;
    }).join(',')).join('\r\n');
    const url = URL.createObjectURL(new Blob([`\uFEFF${csv}`], { type: 'text/csv;charset=utf-8' }));
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = `stockroom-products-${new Date().toISOString().slice(0, 10)}.csv`;
    anchor.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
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
}
