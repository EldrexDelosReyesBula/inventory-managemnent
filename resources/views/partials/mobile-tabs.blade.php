<nav class="mobile-tabs" aria-label="Mobile navigation">
    <button type="button" class="tab {{ ($activePage ?? 'dashboard') === 'dashboard' ? 'active' : '' }}" data-page="dashboard" onclick="showPage('dashboard')"><i class="fa-solid fa-house tab-icon" aria-hidden="true"></i><span>Home</span></button>
    <button type="button" class="tab {{ in_array(($activePage ?? ''), ['inventory', 'products', 'stock', 'stock-in', 'stock-out', 'inventory-management', 'low-stock']) ? 'active' : '' }}" data-page="inventory" onclick="showPage('inventory')"><i class="fa-solid fa-boxes-stacked tab-icon" aria-hidden="true"></i><span>Inventory</span></button>
    <button type="button" class="tab {{ ($activePage ?? '') === 'add-product' ? 'active' : '' }}" data-page="add-product" onclick="showPage('add-product')"><i class="fa-solid fa-plus tab-icon" aria-hidden="true"></i><span>Add</span></button>
    <button type="button" class="tab {{ ($activePage ?? '') === 'reports' ? 'active' : '' }}" data-page="reports" onclick="showPage('reports')"><i class="fa-solid fa-chart-simple tab-icon" aria-hidden="true"></i><span>Analytics</span></button>
    <button type="button" class="tab {{ ($activePage ?? '') === 'settings' ? 'active' : '' }}" data-page="settings" onclick="showPage('settings')"><i class="fa-solid fa-gear tab-icon" aria-hidden="true"></i><span>Settings</span></button>
</nav>
