<aside class="sidebar" id="sidebar" aria-label="Primary navigation">
    <div class="sidebar-header">
        <button class="sidebar-brand" type="button" onclick="showPage('dashboard')" aria-label="Stockroom dashboard">
            <span class="sidebar-brand-icon"><img src="{{ asset('images/ics-logo.svg') }}" alt="" width="42" height="42"></span>
            <span class="sidebar-brand-copy"><strong>Stockroom</strong><small>INVENTORY WORKSPACE</small></span>
        </button>
        <button class="sidebar-close-btn" type="button" onclick="closeSidebar()" aria-label="Close navigation"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>

    <nav class="sidebar-nav" aria-label="Main navigation">
        <p class="nav-section-label">Workspace</p>
        <button type="button" class="side-link {{ ($activePage ?? 'dashboard') === 'dashboard' ? 'active' : '' }}" data-page="dashboard" onclick="showPage('dashboard'); closeSidebar();">
            <i class="fa-solid fa-house" aria-hidden="true"></i><span class="side-link-label">Dashboard</span>
        </button>

        <div class="side-group">
            <button type="button" class="side-link side-link-toggle {{ in_array(($activePage ?? ''), ['inventory', 'products', 'stock', 'inventory-management', 'low-stock', 'purchase-orders']) ? 'active' : '' }}" id="sideInventoryToggle" onclick="toggleSideInventory()" aria-expanded="{{ in_array(($activePage ?? ''), ['inventory', 'products', 'stock', 'inventory-management', 'low-stock', 'purchase-orders']) ? 'true' : 'false' }}" aria-controls="sideInventory">
                <i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i><span class="side-link-label">Inventory</span><i class="fa-solid fa-chevron-down side-arrow" id="sideArrow" aria-hidden="true"></i>
            </button>
            <div class="side-dropdown {{ in_array(($activePage ?? ''), ['inventory', 'products', 'stock', 'inventory-management', 'low-stock', 'purchase-orders']) ? 'show' : '' }}" id="sideInventory">
                <button type="button" class="side-sub-link {{ ($activePage ?? '') === 'inventory' ? 'active' : '' }}" data-page="inventory" onclick="showPage('inventory'); closeSidebar();"><i class="fa-solid fa-table-cells-large" aria-hidden="true"></i><span>Overview</span></button>
                <button type="button" class="side-sub-link {{ ($activePage ?? '') === 'products' ? 'active' : '' }}" data-page="products" onclick="showPage('products'); closeSidebar();"><i class="fa-solid fa-tag" aria-hidden="true"></i><span>Products</span></button>
                <button type="button" class="side-sub-link {{ ($activePage ?? '') === 'stock' ? 'active' : '' }}" data-page="stock" onclick="showPage('stock'); closeSidebar();"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i><span>Stock levels</span></button>
                <button type="button" class="side-sub-link {{ ($activePage ?? '') === 'low-stock' ? 'active' : '' }}" data-page="low-stock" onclick="showPage('low-stock'); closeSidebar();"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>Low stock</span><span class="nav-alert-dot" aria-hidden="true"></span></button>
                <button type="button" class="side-sub-link {{ ($activePage ?? '') === 'purchase-orders' ? 'active' : '' }}" data-page="purchase-orders" onclick="showPage('purchase-orders'); closeSidebar();"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i><span>Purchase orders</span></button>
                <button type="button" class="side-sub-link {{ ($activePage ?? '') === 'inventory-management' ? 'active' : '' }}" data-page="inventory-management" onclick="showPage('inventory-management'); closeSidebar();"><i class="fa-solid fa-sliders" aria-hidden="true"></i><span>Management</span></button>
            </div>
        </div>

        <p class="nav-section-label nav-section-spaced">Operations</p>
        <button type="button" class="side-link {{ ($activePage ?? '') === 'stock-in' ? 'active' : '' }}" data-page="stock-in" onclick="showPage('stock-in'); closeSidebar();"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i><span class="side-link-label">Receive stock</span></button>
        <button type="button" class="side-link {{ ($activePage ?? '') === 'stock-out' ? 'active' : '' }}" data-page="stock-out" onclick="showPage('stock-out'); closeSidebar();"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i><span class="side-link-label">Issue stock</span></button>
        <button type="button" class="side-link {{ ($activePage ?? '') === 'add-product' ? 'active' : '' }}" data-page="add-product" onclick="showPage('add-product'); closeSidebar();"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i><span class="side-link-label">Add product</span></button>

        <p class="nav-section-label nav-section-spaced">Manage</p>
        <button type="button" class="side-link {{ ($activePage ?? '') === 'suppliers' ? 'active' : '' }}" data-page="suppliers" onclick="showPage('suppliers'); closeSidebar();"><i class="fa-solid fa-truck" aria-hidden="true"></i><span class="side-link-label">Suppliers</span></button>
        <button type="button" class="side-link {{ ($activePage ?? '') === 'reports' ? 'active' : '' }}" data-page="reports" onclick="showPage('reports'); closeSidebar();"><i class="fa-solid fa-chart-simple" aria-hidden="true"></i><span class="side-link-label">Analytics</span></button>
        <button type="button" class="side-link {{ ($activePage ?? '') === 'notifications' ? 'active' : '' }}" data-page="notifications" onclick="showPage('notifications'); closeSidebar();"><i class="fa-solid fa-bell" aria-hidden="true"></i><span class="side-link-label">Notifications</span><span class="nav-badge" id="navNotifBadge" hidden>0</span></button>
        <a class="side-link" href="{{ route('docs.index') }}"><i class="fa-solid fa-book-open" aria-hidden="true"></i><span class="side-link-label">Public Docs</span></a>
    </nav>

    <div class="sidebar-bottom">
        <button type="button" class="side-link {{ ($activePage ?? '') === 'settings' ? 'active' : '' }}" data-page="settings" onclick="showPage('settings'); closeSidebar();"><i class="fa-solid fa-gear" aria-hidden="true"></i><span class="side-link-label">Settings</span></button>
        <div class="sidebar-footer"><span class="sidebar-footer-mark">ICS</span><span><strong>Inventory system</strong><small>Navotas Polytechnic College</small></span></div>
        @if (session('onepass_user'))
            <p class="sidebar-onepass-status"><span class="status-dot" aria-hidden="true"></span> OnePass connected</p>
        @endif
    </div>
</aside>
<div class="sidebar-overlay" id="overlay" onclick="closeSidebar()" aria-hidden="true"></div>
