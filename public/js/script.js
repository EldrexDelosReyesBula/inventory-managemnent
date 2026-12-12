/**
 * @file script.js
 * @description Application orchestrator: navigation, sidebar, topbar panels,
 * product manager, supplier manager, and global events.
 * All sub-modules are in ./modules/.
 */

import { showPage, updateNavActiveStates, inventorySubPages } from './modules/navigation.js';
import { openSidebar, closeSidebar, toggleSideInventory } from './modules/sidebar.js';
import { initGlobalListeners } from './modules/events.js';
import { openEditProductModal, closeEditProductModal, openEditCategoryModal, closeEditCategoryModal, filterProductsTable, initProductManager } from './modules/product-manager.js';
import { openAddSupplierModal, closeAddSupplierModal, openEditSupplierModal, closeEditSupplierModal, openEmailSuppliersModal, closeEmailSuppliersModal, openReorderModal, closeReorderModal, openStockInModal, closeStockInModal, closeCriticalStockModal, initSupplierManager } from './modules/supplier-manager.js';
import { initTopbar, toggleNotifPanel, closeNotifPanel, toggleProfilePanel, closeProfilePanel } from './modules/topbar.js';
import { initGlobalSearch } from './modules/global-search.js';
import { initNotificationsPage, loadNotificationsPage } from './modules/notifications-page.js';
import { initAnalyticsPeriods } from './modules/analytics-periods.js';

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