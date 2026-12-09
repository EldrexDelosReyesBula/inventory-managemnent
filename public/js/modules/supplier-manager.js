/**
 * @file supplier-manager.js
 * @description Provides interactive modal management and helpers for adding and editing suppliers.
 */

/**
 * Opens the Add Supplier modal dialog.
 *
 * @returns {void}
 */
export function openAddSupplierModal() {
    const modal = document.getElementById('addSupplierModal');
    if (modal) {
        modal.classList.add('show');
        const firstInput = /** @type {HTMLInputElement|null} */ (document.getElementById('addSupplierName'));
        firstInput?.focus();
    }
}

/**
 * Closes the Add Supplier modal dialog.
 *
 * @returns {void}
 */
export function closeAddSupplierModal() {
    const modal = document.getElementById('addSupplierModal');
    if (modal) {
        modal.classList.remove('show');
    }
}

/**
 * Opens and populates the Edit Supplier modal dialog.
 *
 * @param {Object} supplier - Supplier attributes to edit.
 * @param {number|string} supplier.id
 * @param {string} supplier.name
 * @param {string} supplier.email
 * @param {string} supplier.phone
 * @param {string} supplier.supplied_items
 * @param {string} [supplier.store_address]
 * @param {string} [supplier.owner_name]
 * @param {string} [supplier.owner_email]
 * @param {string} [supplier.owner_phone]
 * @returns {void}
 */
export function openEditSupplierModal(supplier) {
    const modal = document.getElementById('editSupplierModal');
    const form  = /** @type {HTMLFormElement|null} */ (document.getElementById('editSupplierForm'));

    if (!modal || !form) return;

    form.action = `/suppliers/${supplier.id}`;

    const setVal = (id, val) => {
        const input = /** @type {HTMLInputElement|HTMLTextAreaElement|null} */ (document.getElementById(id));
        if (input) input.value = val ?? '';
    };

    setVal('editSupplierName', supplier.name);
    setVal('editSupplierEmail', supplier.email);
    setVal('editSupplierPhone', supplier.phone);
    setVal('editSupplierItems', supplier.supplied_items);
    setVal('editSupplierStoreAddress', supplier.store_address);
    setVal('editSupplierOwnerName', supplier.owner_name);
    setVal('editSupplierOwnerEmail', supplier.owner_email);
    setVal('editSupplierOwnerPhone', supplier.owner_phone);

    modal.classList.add('show');
    document.getElementById('editSupplierName')?.focus();
}

/**
 * Closes the Edit Supplier modal dialog.
 *
 * @returns {void}
 */
export function closeEditSupplierModal() {
    const modal = document.getElementById('editSupplierModal');
    if (modal) {
        modal.classList.remove('show');
    }
}

export function openStockInModal(purchaseOrder = null) {
    const modal = document.getElementById('stockInModal');
    const purchaseOrderId = /** @type {HTMLInputElement|null} */ (document.getElementById('stockInPurchaseOrderId'));
    const productSelect = /** @type {HTMLSelectElement|null} */ (document.getElementById('stockInSku'));
    const quantity = /** @type {HTMLInputElement|null} */ (document.getElementById('stockInQty'));
    const notes = /** @type {HTMLTextAreaElement|null} */ (document.getElementById('stockInNotes'));
    if (purchaseOrderId) purchaseOrderId.value = purchaseOrder?.id ?? '';
    if (productSelect && purchaseOrder) productSelect.value = purchaseOrder.sku;
    if (quantity && purchaseOrder) quantity.value = String(purchaseOrder.remaining);
    if (notes && purchaseOrder) notes.value = `Purchase order ${purchaseOrder.id}`;
    modal?.classList.add('show');
    productSelect?.focus();
}

export function closeStockInModal() {
    document.getElementById('stockInModal')?.classList.remove('show');
}

export function openReorderModal(product) {
    const modal = document.getElementById('reorderModal');
    const form = /** @type {HTMLFormElement|null} */ (document.getElementById('reorderForm'));
    if (!modal || !form) return;

    form.action = `/stock/${encodeURIComponent(product.id)}/reorder`;
    document.getElementById('reorderProductName').textContent = `${product.name} (${product.sku})`;
    document.getElementById('reorderSupplierName').textContent = product.supplier || 'No supplier assigned';
    document.getElementById('reorderInventorySummary').textContent =
        `On hand: ${Number(product.quantity)} pcs · Reorder point: ${Number(product.reorder_point)} pcs`;
    const quantity = /** @type {HTMLInputElement|null} */ (document.getElementById('reorderQuantity'));
    if (quantity) quantity.value = String(Math.max(Number(product.reorder_point) * 2, 20));
    modal.classList.add('show');
    quantity?.focus();
}

export function closeReorderModal() {
    document.getElementById('reorderModal')?.classList.remove('show');
}

export function openEmailSuppliersModal() {
    const modal = document.getElementById('emailSuppliersModal');
    modal?.classList.add('show');
    document.getElementById('emailSubject')?.focus();
}

export function closeEmailSuppliersModal() {
    document.getElementById('emailSuppliersModal')?.classList.remove('show');
}

export function closeCriticalStockModal() {
    document.getElementById('criticalStockModal')?.classList.remove('show');
}

/**
 * Initializes event listeners for supplier modals.
 *
 * @returns {void}
 */
export function initSupplierManager() {
    // Backdrop click dismissal for supplier modals
    ['addSupplierModal', 'editSupplierModal', 'stockInModal', 'reorderModal', 'emailSuppliersModal', 'criticalStockModal'].forEach((modalId) => {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.addEventListener('click', (event) => {
                if (event.target === modal) {
                    modal.classList.remove('show');
                }
            });
        }
    });

    const recipientMode = /** @type {HTMLSelectElement|null} */ (document.getElementById('emailRecipientMode'));
    const recipientList = document.getElementById('emailSupplierChoices');
    const updateRecipientList = () => {
        if (!recipientMode || !recipientList) return;
        const selected = recipientMode.value === 'selected';
        recipientList.hidden = !selected;
        recipientList.querySelectorAll('input[name="supplier_ids[]"]').forEach((input, index) => {
            /** @type {HTMLInputElement} */ (input).disabled = !selected;
            /** @type {HTMLInputElement} */ (input).required = selected && index === 0;
        });
    };
    recipientMode?.addEventListener('change', updateRecipientList);
    updateRecipientList();

    const criticalStockModal = document.getElementById('criticalStockModal');
    if (criticalStockModal?.dataset.autoOpen === 'true') {
        criticalStockModal.classList.add('show');
    }

    // Escape key dismissal
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeAddSupplierModal();
            closeEditSupplierModal();
            closeStockInModal();
            closeReorderModal();
            closeEmailSuppliersModal();
            closeCriticalStockModal();
        }
    });
}
