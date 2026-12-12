/**
 * @file script.js
 * @description Application orchestrator: navigation, sidebar, topbar panels,
 * product manager, supplier manager, and global events.
 * All sub-modules are in ./modules/.
 */

// Modules are imported dynamically with the same ?v= cache-bust token as
// this entry script (set in layouts/app.blade.php from the newest mtime
// across all JS files). Static unversioned imports can be served stale
// from browser cache while this entry is fresh; a named-export mismatch
// then fails linking for the ENTIRE module graph, leaving every inline
// onclick handler (showPage, modals, ...) undefined and the UI frozen.
const moduleVersion = new URL(import.meta.url).searchParams.get('v');
const moduleUrl = (/** @type {string} */ path) => (moduleVersion ? `${path}?v=${moduleVersion}` : path);

const { showPage, updateNavActiveStates, inventorySubPages } = await import(moduleUrl('./modules/navigation.js'));
const { openSidebar, closeSidebar, toggleSideInventory } = await import(moduleUrl('./modules/sidebar.js'));
const { initGlobalListeners } = await import(moduleUrl('./modules/events.js'));
const { openEditProductModal, closeEditProductModal, openEditCategoryModal, closeEditCategoryModal, filterProductsTable, initProductManager } = await import(moduleUrl('./modules/product-manager.js'));
const { openAddSupplierModal, closeAddSupplierModal, openEditSupplierModal, closeEditSupplierModal, openEmailSuppliersModal, closeEmailSuppliersModal, openReorderModal, closeReorderModal, openStockInModal, closeStockInModal, closeCriticalStockModal, initSupplierManager } = await import(moduleUrl('./modules/supplier-manager.js'));
const { initTopbar, toggleNotifPanel, closeNotifPanel, toggleProfilePanel, closeProfilePanel } = await import(moduleUrl('./modules/topbar.js'));
const { initGlobalSearch } = await import(moduleUrl('./modules/global-search.js'));
const { initNotificationsPage, loadNotificationsPage } = await import(moduleUrl('./modules/notifications-page.js'));
const { initAnalyticsPeriods } = await import(moduleUrl('./modules/analytics-periods.js'));

// ---- Window globals for Blade template inline handlers ----
window.showPage               = showPage;
window.updateNavActiveStates  = updateNavActiveStates;
window.inventorySubPages      = inventorySubPages;
window.openSidebar            = openSidebar;
window.closeSidebar           = closeSidebar;
window.toggleSideInventory    = toggleSideInventory;
window.openEditProductModal   = openEditProductModal;
window.closeEditProductModal  = closeEditProductModal;
window.openEditCategoryModal  = openEditCategoryModal;
window.closeEditCategoryModal = closeEditCategoryModal;
window.filterProductsTable    = filterProductsTable;
window.openAddSupplierModal   = openAddSupplierModal;
window.closeAddSupplierModal  = closeAddSupplierModal;
window.openEditSupplierModal  = openEditSupplierModal;
window.closeEditSupplierModal = closeEditSupplierModal;
window.openEmailSuppliersModal = openEmailSuppliersModal;
window.closeEmailSuppliersModal = closeEmailSuppliersModal;
window.openReorderModal = openReorderModal;
window.closeReorderModal = closeReorderModal;
window.openStockInModal = openStockInModal;
window.closeStockInModal = closeStockInModal;
window.closeCriticalStockModal = closeCriticalStockModal;
window.loadNotificationsPage  = loadNotificationsPage;
window.toggleNotifPanel       = toggleNotifPanel;
window.closeNotifPanel        = closeNotifPanel;
window.toggleProfilePanel     = toggleProfilePanel;
window.closeProfilePanel      = closeProfilePanel;

// ---- Bootstrap all modules ----
// Each initializer runs in isolation: one module failing (e.g. on an
// unexpected page state) must not prevent the remaining modules — such as
// the analytics period tabs — from being wired up.
const initAll = () => {
    [
        initGlobalListeners,
        initProductManager,
        initSupplierManager,
        initTopbar,
        initGlobalSearch,
        initNotificationsPage,
        initAnalyticsPeriods,
    ].forEach((init) => {
        try {
            init();
        } catch (error) {
            console.error(`[ics-ims] ${init.name || 'module'} failed to initialize`, error);
        }
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
} else {
    initAll();
}

export {
    showPage,
    updateNavActiveStates,
    openSidebar,
    closeSidebar,
    toggleSideInventory,
    openEditProductModal,
    closeEditProductModal,
    openEditCategoryModal,
    closeEditCategoryModal,
    filterProductsTable,
    openAddSupplierModal,
    closeAddSupplierModal,
    openEditSupplierModal,
    closeEditSupplierModal,
    closeCriticalStockModal,
    toggleNotifPanel,
    closeNotifPanel,
    toggleProfilePanel,
    closeProfilePanel,
    initAll,
};
