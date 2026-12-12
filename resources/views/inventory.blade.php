@extends('layouts.app')

@section('title', 'ICS IMS — Inventory workspace')

@section('content')

    {{-- 1. Dashboard View --}}
    <section class="page {{ ($activePage ?? 'dashboard') === 'dashboard' ? 'active' : '' }}" id="dashboard">
        <div class="page-header">
            <div class="page-header-text">
                <h1>Dashboard</h1>
                <p>Real-time overview of stock levels, inventory status, and recent movements.</p>
            </div>
            <div class="page-header-actions">
                <button type="button" class="btn btn-outline" onclick="showPage('stock-in'); openStockInModal()">
                    <i class="fa-solid fa-arrow-down" aria-hidden="true"></i> Receive stock
                </button>
                <button type="button" class="btn btn-primary" onclick="showPage('add-product')">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i> Add product
                </button>
            </div>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-card-icon blue">
                    <i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i>
                </div>
                <div>
                    <div class="stat-label">Total Products</div>
                    <div class="stat-value">{{ number_format($totalItems) }}</div>
                    <div class="stat-sub">{{ number_format($totalQuantity) }} total units</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-card-icon red">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                </div>
                <div>
                    <div class="stat-label">Low Stock Alerts</div>
                    <div class="stat-value text-danger">{{ number_format($lowStockCount) }}</div>
                    <div class="stat-sub">At or below reorder point</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-card-icon red">
                    <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                </div>
                <div>
                    <div class="stat-label">Critical Restocks</div>
                    <div class="stat-value text-danger">{{ number_format($criticalStockCount) }}</div>
                    <div class="stat-sub">At or below half the reorder point</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-card-icon amber">
                    <i class="fa-solid fa-bell" aria-hidden="true"></i>
                </div>
                <div>
                    <div class="stat-label">Approaching Reorder</div>
                    <div class="stat-value">{{ number_format($nearStockCount) }}</div>
                    <div class="stat-sub">Within 2× reorder point</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-card-icon green">
                    <i class="fa-solid fa-arrow-down" aria-hidden="true"></i>
                </div>
                <div>
                    <div class="stat-label">Stock In Today</div>
                    <div class="stat-value text-success">+{{ number_format($stockInToday) }}</div>
                    <div class="stat-sub">Units received today</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-card-icon amber">
                    <i class="fa-solid fa-truck" aria-hidden="true"></i>
                </div>
                <div>
                    <div class="stat-label">Suppliers</div>
                    <div class="stat-value">{{ number_format($suppliers->count()) }}</div>
                    <div class="stat-sub">Active vendor contacts</div>
                </div>
            </div>
        </div>

        {{-- Admin analytics: 7-day activity + live movement feed --}}
        <div class="admin-analytics-grid">
            <div class="card analytics-card">
                <div class="chart-header">
                    <div>
                        <p class="card-title"><i class="fa-solid fa-chart-column" aria-hidden="true"></i> Stock activity · last 7 days</p>
                        <p class="form-help">Received above the axis, dispatched below it (log scale, so a bulk receive doesn't flatten the other days).</p>
                    </div>
                    <div class="chart-legend">
                        <div class="legend-item"><span class="legend-dot legend-blue"></span><span>In</span></div>
                        <div class="legend-item"><span class="legend-dot legend-gray"></span><span>Out</span></div>
                    </div>
                </div>
                <div class="mini-chart is-diverging" role="img" aria-label="Stock in (above axis) and out (below axis) over the last 7 days, log scale">
                    @foreach ($dailyMovements as $day)
                        @php
                            // Log-compressed heights: a bulk receive must not flatten
                            // ordinary dispatches to invisibility. Zero stays a tick on the axis.
                            $logH = fn (int $v): int => $v > 0 ? max(10, round(log10($v + 1) / log10($maxDailyQty + 1) * 100)) : 0;
                            $net = (int) $day['in'] - (int) $day['out'];
                            $tooltip = $day['label'].' '.$day['date'].': In '.number_format($day['in']).' pcs · Out '.number_format($day['out']).' pcs · Net '.($net >= 0 ? '+' : '−').number_format(abs($net)).' pcs';
                        @endphp
                        <div class="mini-col">
                            <div class="mini-bars diverging">
                                <div class="mini-diverge-half is-above">
                                    <div class="mini-bar in {{ $day['in'] > 0 ? '' : 'is-zero' }}" style="height: {{ $logH((int) $day['in']) }}%;" title="{{ $tooltip }}"></div>
                                </div>
                                <div class="mini-diverge-half is-below">
                                    <div class="mini-bar out {{ $day['out'] > 0 ? '' : 'is-zero' }}" style="height: {{ $logH((int) $day['out']) }}%;" title="{{ $tooltip }}"></div>
                                </div>
                            </div>
                            <span class="mini-label {{ $day['is_today'] ? 'is-today' : '' }}">{{ $day['is_today'] ? 'Today' : $day['label'] }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="analytics-foot">
                    <span><strong>{{ number_format($movementsTodayCount) }}</strong> movements today</span>
                    <button type="button" class="btn-sm btn-outline" onclick="showPage('reports')">Open analytics</button>
                </div>
            </div>

            <div class="card activity-card">
                <p class="card-title"><i class="fa-solid fa-bolt" aria-hidden="true"></i> Recent activity</p>
                <ul class="activity-feed">
                    @forelse ($recentMovements as $movement)
                        <li>
                            <span class="activity-icon {{ $movement->type === 'in' ? 'is-in' : 'is-out' }}" aria-hidden="true">
                                <i class="fa-solid {{ $movement->type === 'in' ? 'fa-arrow-down' : 'fa-arrow-up' }}"></i>
                            </span>
                            <span class="activity-main">
                                <strong>{{ $movement->product?->name ?? 'Inventory item' }}</strong>
                                <small>{{ $movement->created_at ? \Carbon\Carbon::parse($movement->created_at)->diffForHumans() : '' }}</small>
                            </span>
                            <span class="activity-qty {{ $movement->type === 'in' ? 'text-success' : 'text-danger' }}">{{ $movement->type === 'in' ? '+' : '−' }}{{ number_format($movement->quantity) }}</span>
                        </li>
                    @empty
                        <li class="activity-empty"><i class="fa-solid fa-inbox" aria-hidden="true"></i> No stock movements yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        <div class="card">
            <p class="card-title">
                <i class="fa-solid fa-bell" aria-hidden="true" style="color:var(--brand-600);margin-right:7px;"></i>
                Restock Attention
            </p>
            <p class="form-help">Early warning begins at twice the reorder point ({{ $lowStockThreshold * 2 }} units for the workspace default). Critical stock is half the product's reorder point or lower.</p>
            <div class="table-responsive dashboard-attention-wrap">
                <table class="simple-table mobile-card-table dashboard-attention-table" aria-label="Products requiring restock attention">
                    <thead>
                        <tr><th>Product</th><th>Available</th><th>Reorder point</th><th>Status</th><th>Supplier / action</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($attentionProducts as $product)
                            <tr>
                                <td data-label="Product"><strong>{{ $product->name }}</strong> <code>{{ $product->sku }}</code></td>
                                <td data-label="Available">{{ number_format($product->quantity) }} pcs</td>
                                <td data-label="Reorder point">{{ number_format($product->reorder_point) }} pcs</td>
                                <td data-label="Status"><span class="badge {{ $product->status_badge_class }}">{{ $product->status_label }}</span></td>
                                <td data-label="Supplier / action">
                                    @if ($product->supplier && $product->isLowStock())
                                        <button class="btn-sm btn-outline" type="button" onclick="showPage('low-stock')">Create restock order</button>
                                    @elseif (! $product->supplier)
                                        <button class="btn-sm btn-outline" type="button" onclick="showPage('products')">Assign supplier</button>
                                    @else
                                        <span class="text-muted">{{ $product->supplier->name }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" style="text-align:center;color:var(--n-400);padding:20px;">No products are approaching their reorder point.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <p class="card-title">
                <i class="fa-solid fa-clock-rotate-left" aria-hidden="true" style="color:var(--brand-600);margin-right:7px;"></i>
                Recent Inventory Items
            </p>
            <div class="table-responsive dashboard-recent-wrap">
                <table class="simple-table mobile-card-table dashboard-recent-table" aria-label="Recent inventory items">
                    <thead>
                        <tr>
                            <th scope="col">Item Name</th>
                            <th scope="col">SKU</th>
                            <th scope="col">Category</th>
                            <th scope="col">Quantity</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recentProducts as $product)
                            <tr>
                                <td data-label="Item name"><strong>{{ $product->name }}</strong></td>
                                <td data-label="SKU"><code>{{ $product->sku }}</code></td>
                                <td data-label="Category">{{ $product->category }}</td>
                                <td data-label="Quantity">{{ number_format($product->quantity) }} pcs</td>
                                <td data-label="Status">
                                    <span class="badge {{ $product->status_badge_class }}">
                                        {{ $product->status_label }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" style="text-align:center;color:var(--n-400);padding:32px 14px;">
                                    <i class="fa-solid fa-inbox" style="display:block;font-size:22px;margin-bottom:8px;" aria-hidden="true"></i>
                                    No inventory products registered yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- 2. Inventory Overview --}}
    <section class="page {{ ($activePage ?? '') === 'inventory' ? 'active' : '' }}" id="inventory">
        <div class="page-header">
            <h1>Inventory Overview</h1>
            <p>Comprehensive list of stock items and warehouse locations.</p>
        </div>
        <div class="card">
            <div class="table-responsive">
                <table class="simple-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>SKU</th>
                            <th>Location</th>
                            <th>Available</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($products as $product)
                            <tr>
                                <td><strong>{{ $product->name }}</strong></td>
                                <td>{{ $product->sku }}</td>
                                <td>{{ $product->location ?? 'Warehouse Floor' }}</td>
                                <td>{{ number_format($product->quantity) }} pcs</td>
                                <td>
                                    <span class="badge {{ $product->status_badge_class }}">
                                        {{ $product->status_label }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" style="text-align: center; color: #64748b;">No products available.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- 3. Products List --}}
    <section class="page {{ ($activePage ?? '') === 'products' ? 'active' : '' }}" id="products">
        <div class="page-header">
            <div class="page-header-text">
                <h1>Products List</h1>
                <p>Manage product catalog, unit pricing, categories, and SKU codes.</p>
            </div>
        </div>
        <div class="card">
            {{-- Search & Filter Toolbar --}}
            <div class="table-toolbar">
                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" id="productSearchInput" placeholder="Search by name or SKU..." autocomplete="off">
                </div>
                <select class="filter-select" id="productCategoryFilter">
                    <option value="ALL">All Categories</option>
                    @foreach ($categories as $cat)
                        <option value="{{ strtoupper($cat) }}">{{ $cat }}</option>
                    @endforeach
                </select>
                <button type="button" class="btn btn-outline export-products-btn" id="exportProductsBtn">
                    <i class="fa-solid fa-file-excel" aria-hidden="true"></i> Export spreadsheet
                </button>
            </div>

            <div class="table-responsive">
                <table class="simple-table" id="productsTable">
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Product Name</th>
                            <th>Category</th>
                            <th>Unit Price</th>
                            <th>Quantity</th>
                            <th>Reorder Point</th>
                            <th>Status</th>
                            <th style="text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($products as $product)
                            <tr class="product-row"
                                data-name="{{ $product->name }}"
                                data-sku="{{ $product->sku }}"
                                data-category="{{ strtoupper($product->category) }}">
                                <td><code>{{ $product->sku }}</code></td>
                                <td><strong>{{ $product->name }}</strong></td>
                                <td>{{ $product->category }}</td>
                                <td>{{ $currencySymbol }}{{ number_format($product->price, 2) }}</td>
                                <td>{{ number_format($product->quantity) }}</td>
                                <td>{{ number_format($product->reorder_point) }}</td>
                                <td>
                                    <span class="badge {{ $product->status_badge_class }}">
                                        {{ $product->status_label }}
                                    </span>
                                </td>
                                <td>
                                    <div class="actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="btn-sm btn-outline barcode-print-trigger" data-print-barcode data-sku="{{ $product->sku }}" data-name="{{ $product->name }}" aria-label="Print barcode label for {{ $product->name }}">
                                            <i class="fa-solid fa-barcode" aria-hidden="true"></i> Label
                                        </button>
                                        <button type="button" class="btn-sm btn-outline"
                                            onclick="openEditProductModal({{ json_encode([
                                                'id'            => $product->id,
                                                'name'          => $product->name,
                                                'sku'           => $product->sku,
                                                'category'      => $product->category,
                                                'supplier_id'   => $product->supplier_id,
                                                'location'      => $product->location,
                                                'quantity'      => $product->quantity,
                                                'reorder_point' => $product->reorder_point,
                                                'reorder_point_custom' => $product->reorder_point_custom,
                                                'price'         => $product->price,
                                            ]) }})">
                                            <i class="fa-solid fa-pen-to-square"></i> Edit
                                        </button>
                                        <form method="POST" action="{{ route('products.destroy', $product->id) }}"
                                            onsubmit="return confirm('Are you sure you want to delete {{ addslashes($product->name) }} ({{ $product->sku }})?');"
                                            style="display: inline;">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn-sm btn-danger-sm">
                                                <i class="fa-solid fa-trash"></i> Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" style="text-align: center; color: #64748b;">No products found in the catalog.</td>
                            </tr>
                        @endforelse
                        <tr id="productsEmptyFilterRow" style="display: none;">
                            <td colspan="8" style="text-align: center; color: #64748b; padding: 20px;">
                                <i class="fa-solid fa-circle-info" style="margin-right: 6px;"></i> No products match your filter criteria.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- 4. Stock Management --}}
    <section class="page {{ ($activePage ?? '') === 'stock' ? 'active' : '' }}" id="stock">
        <div class="page-header">
            <h1>Stock Management</h1>
            <p>Audit, adjust, and monitor inventory quantities across warehouses.</p>
        </div>
        <div class="card">
            <div class="table-responsive">
                <table class="simple-table">
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Item Name</th>
                            <th>Current Qty</th>
                            <th>Reorder Threshold</th>
                            <th>Audit Status</th>
                            <th>Quick Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($products as $product)
                            <tr>
                                <td><code>{{ $product->sku }}</code></td>
                                <td>
                                    <strong>{{ $product->name }}</strong>
                                    <div style="font-size: 11.5px; color: var(--n-400); margin-top: 2px;">
                                        <i class="fa-solid fa-truck" style="font-size: 10px;"></i> {{ $product->supplier->name ?? 'No Supplier Assigned' }}
                                    </div>
                                </td>
                                <td style="{{ $product->isLowStock() ? 'color: #dc2626; font-weight: 600;' : '' }}">
                                    {{ number_format($product->quantity) }} pcs
                                </td>
                                <td>{{ number_format($product->reorder_point) }} pcs</td>
                                <td>
                                    <span class="badge {{ $product->status_badge_class }}">
                                        {{ $product->status_label }}
                                    </span>
                                </td>
                                <td>
                                    @if ($product->isLowStock())
                                        @if ($product->supplier)
                                            <button class="btn btn-primary" type="button" style="padding: 4px 10px; font-size: 12px;"
                                                onclick="openReorderModal(@js(['id' => $product->id, 'name' => $product->name, 'sku' => $product->sku, 'quantity' => $product->quantity, 'reorder_point' => $product->reorder_point, 'supplier' => $product->supplier->name]))"
                                                title="Create a purchase order with a custom quantity">
                                                <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i> Order
                                            </button>
                                        @else
                                            <span class="badge badge-warning" title="Assign a supplier before creating an order">Assign supplier</span>
                                        @endif
                                    @else
                                        <span style="color: #64748b; font-size: 12px;">Sufficient</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="text-align: center; color: #64748b;">No stock items recorded.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- 5. Stock In --}}
    <section class="page {{ ($activePage ?? '') === 'stock-in' ? 'active' : '' }}" id="stock-in">
        <div class="page-header page-header-with-action">
            <div>
                <h1>Stock In</h1>
                <p>Only received deliveries change on-hand quantities. Record the shipment and its purchase-order reference.</p>
            </div>
            <button type="button" class="btn btn-primary" onclick="openStockInModal()">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Record stock received
            </button>
        </div>
        <div class="card stock-operation-card">
            <div class="form-group stock-scan-field">
                <label for="stockInPageBarcodeScan"><i class="fa-solid fa-barcode" aria-hidden="true"></i> Scan or search existing product</label>
                <div class="stock-scan-row">
                    <input type="text" id="stockInPageBarcodeScan" placeholder="Search by name or SKU, scan, or enter an exact SKU…" autocomplete="off">
                    <button type="button" class="stock-camera-btn" data-open-camera data-camera-target="stockInPageBarcodeScan">
                        <i class="fa-solid fa-camera" aria-hidden="true"></i> Camera
                    </button>
                    <span class="scan-status" id="stockInPageScanStatus" aria-live="polite"></span>
                </div>
            </div>
            <form method="POST" action="{{ route('stock.in') }}">
                @csrf
                <div class="form-grid">
                    <div class="form-group">
                        <label for="stockInPageSku">Product</label>
                        <select name="sku" id="stockInPageSku" required>
                            <option value="" disabled selected>Select a product to receive...</option>
                            @foreach ($products as $p)
                                <option value="{{ $p->sku }}" {{ old('sku') === $p->sku ? 'selected' : '' }}>
                                    {{ $p->sku }} — {{ $p->name }} (On hand: {{ $p->quantity }} pcs)
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="stockInPageQty">Quantity Received</label>
                        <input type="number" name="quantity" id="stockInPageQty" min="1" value="{{ old('quantity') }}" placeholder="e.g. 50" required>
                    </div>
                    <div class="form-group">
                        <label for="stockInPagePurchaseOrder">Purchase Order (optional)</label>
                        <select name="purchase_order_id" id="stockInPagePurchaseOrder">
                            <option value="">No purchase order</option>
                            @foreach ($purchaseOrders as $order)
                                @php
                                    $remainingOrderQuantity = (int) ($order['quantity'] ?? 0) - (int) ($order['received_quantity'] ?? 0);
                                @endphp
                                @if (($order['status'] ?? 'pending') !== 'received' && $remainingOrderQuantity > 0)
                                    <option value="{{ $order['id'] }}"
                                        data-sku="{{ $order['sku'] }}"
                                        data-remaining="{{ $remainingOrderQuantity }}"
                                        {{ old('purchase_order_id') === $order['id'] ? 'selected' : '' }}>
                                        {{ $order['id'] }} — {{ $order['product_name'] }} ({{ $remainingOrderQuantity }} remaining)
                                    </option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="stockInPageNotes">Supplier / delivery notes</label>
                        <textarea name="notes" id="stockInPageNotes" maxlength="255" rows="2" placeholder="Supplier shipment or invoice reference">{{ old('notes') }}</textarea>
                    </div>
                </div>
                <div class="stock-form-footer">
                    <p class="form-help">Stock changes are recorded with an audit movement. Partial purchase-order receipts are supported.</p>
                    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-check" aria-hidden="true"></i> Record receipt</button>
                </div>
            </form>
        </div>
    </section>

    {{-- 6. Stock Out Form --}}
    <section class="page {{ ($activePage ?? '') === 'stock-out' ? 'active' : '' }}" id="stock-out">
        <div class="page-header">
            <div class="page-header-text">
                <h1>Stock Out</h1>
                <p>Record dispatched items, customer orders, and outbound warehouse movements.</p>
            </div>
        </div>
        <div class="card stock-operation-card">
            {{-- Quick Barcode / SKU Scanner input --}}
            <div class="form-group stock-scan-field">
                <label for="stockOutBarcodeScan"><i class="fa-solid fa-barcode" aria-hidden="true"></i> Scan or search existing product</label>
                <div class="stock-scan-row">
                    <input type="text" id="stockOutBarcodeScan" placeholder="Search by name or SKU, scan, or enter an exact SKU…" autocomplete="off">
                    <button type="button" class="stock-camera-btn" data-open-camera data-camera-target="stockOutBarcodeScan">
                        <i class="fa-solid fa-camera" aria-hidden="true"></i> Camera
                    </button>
                    <span class="scan-status" id="stockOutScanStatus" aria-live="polite"></span>
                </div>
            </div>

            <form method="POST" action="{{ route('stock.out') }}">
                @csrf
                <div class="form-grid">
                    <div class="form-group">
                        <label for="stockOutSku">Product</label>
                        <select name="sku" id="stockOutSku" required>
                            <option value="" disabled selected>Select a product to dispatch...</option>
                            @foreach ($products as $p)
                                <option value="{{ $p->sku }}">
                                    {{ $p->sku }} — {{ $p->name }} (Available: {{ $p->quantity }} pcs)
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="stockOutQty">Quantity Dispatched</label>
                        <input type="number" name="quantity" id="stockOutQty" min="1" placeholder="e.g. 10" required>
                    </div>
                </div>
                <div class="form-grid" style="margin-top: 14px;">
                    <div class="form-group">
                        <label for="stockOutDispatchTo">Dispatch to / Recipient</label>
                        <input type="text" name="dispatch_to" id="stockOutDispatchTo" maxlength="255" placeholder="Department, customer, or recipient">
                    </div>
                    <div class="form-group">
                        <label for="stockOutReference">Order / Dispatch Reference</label>
                        <input type="text" name="reference" id="stockOutReference" maxlength="100" placeholder="e.g. Sales Order #1042">
                    </div>
                </div>
                <div class="form-group" style="margin-top: 14px;">
                    <label for="stockOutNotes">Dispatch Notes</label>
                    <textarea name="notes" id="stockOutNotes" maxlength="1000" rows="3" placeholder="Reason, destination details, or handling instructions"></textarea>
                </div>
                <button class="btn btn-primary" type="submit" style="margin-top: 16px;">
                    <i class="fa-solid fa-arrow-up" style="margin-right: 6px;"></i> Record Stock Out
                </button>
            </form>
        </div>
    </section>

    {{-- 7. Inventory Management --}}
    <section class="page {{ ($activePage ?? '') === 'inventory-management' ? 'active' : '' }}" id="inventory-management">
        <div class="page-header">
            <h1>Inventory Management</h1>
            <p>Warehouse layout rules, stock thresholds, and unit controls.</p>
        </div>
        <div class="card">
            <h3 style="font-size: 15px; margin-bottom: 12px; color: #0f172a;">Warehouse Guidelines & Configuration</h3>
            <p style="color: #475569; font-size: 14px; line-height: 1.6; margin-bottom: 16px;">
                Add categories here and set each one's default warehouse location and reorder point — added categories immediately appear in the Add/Edit Product forms.
                Products that don't use a custom reorder point are checked against their category's reorder point (or the workspace default of {{ $lowStockThreshold }} units). Early warnings begin at twice the reorder point, low stock begins at the reorder point, and critical stock begins at half the reorder point.
            </p>

            <form method="POST" action="{{ route('categories.store') }}" style="margin-bottom: 24px;">
                @csrf
                <div class="form-grid">
                    <div class="form-group">
                        <label for="newCategoryName">Category Name</label>
                        <input type="text" name="name" id="newCategoryName" placeholder="e.g. Cables & Wiring" maxlength="80" value="{{ old('name') }}" required>
                    </div>
                    <div class="form-group">
                        <label for="newCategoryLocation">Default Location <span style="color: var(--n-400); font-weight: 400;">(optional)</span></label>
                        <input type="text" name="default_location" id="newCategoryLocation" placeholder="Workspace default: {{ $defaultLocation }}" maxlength="120" value="{{ old('default_location') }}">
                    </div>
                    <div class="form-group">
                        <label for="newCategoryReorderPoint">Default Reorder Point <span style="color: var(--n-400); font-weight: 400;">(optional)</span></label>
                        <input type="number" name="reorder_point" id="newCategoryReorderPoint" placeholder="Workspace default: {{ $lowStockThreshold }}" min="0" value="{{ old('reorder_point') }}">
                    </div>
                </div>
                <button class="btn btn-primary" type="submit" style="margin-top: 12px;">
                    <i class="fa-solid fa-plus" style="margin-right: 6px;"></i> Add category
                </button>
            </form>

            <div class="table-responsive">
                <table class="simple-table">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Active Products</th>
                            <th>Total Units</th>
                            <th>Default Location</th>
                            <th>Reorder Point</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($categoryOverview as $row)
                            <tr>
                                <td>
                                    <strong>{{ $row['name'] }}</strong>
                                    @unless ($row['managed_id'])
                                        <span class="role-badge" style="display: inline-flex; margin-left: 6px;">Not managed yet</span>
                                    @endunless
                                </td>
                                <td>{{ $row['products_count'] }} items</td>
                                <td>{{ number_format($row['total_units']) }} pcs</td>
                                <td>
                                    @if ($row['managed_id'] && $row['default_location'])
                                        {{ $row['default_location'] }}
                                    @else
                                        <span style="color: var(--n-400);">{{ $defaultLocation }} (workspace default)</span>
                                    @endif
                                </td>
                                <td>
                                    {{ number_format($row['reorder_point']) }} pcs
                                    @if ($row['reorder_point_is_default'])
                                        <span style="color: var(--n-400);">(workspace default)</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($row['managed_id'])
                                        <button class="btn btn-outline" type="button" style="padding: 4px 10px; font-size: 12px;"
                                            onclick="openEditCategoryModal(@js(['id' => $row['managed_id'], 'name' => $row['name'], 'default_location' => $row['default_location'], 'reorder_point' => $row['reorder_point_is_default'] ? null : $row['reorder_point']]))">
                                            <i class="fa-solid fa-pen"></i> Edit
                                        </button>
                                        <form method="POST" action="{{ route('categories.destroy', $row['managed_id']) }}" style="display: inline;" onsubmit="return confirm('Delete the {{ $row['name'] }} category? This cannot be undone.');">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn-sm btn-danger-sm" type="submit" style="padding: 4px 10px; font-size: 12px;">
                                                <i class="fa-solid fa-trash"></i> Delete
                                            </button>
                                        </form>
                                    @else
                                        {{-- Product-only category: one-click promotion into a managed category. --}}
                                        <form method="POST" action="{{ route('categories.store') }}" style="display: inline-flex; gap: 6px; align-items: center;">
                                            @csrf
                                            <input type="hidden" name="name" value="{{ $row['name'] }}">
                                            <input type="text" name="default_location" placeholder="Default location (optional)" maxlength="120" style="width: 150px;" aria-label="Default location for {{ $row['name'] }}">
                                            <input type="number" name="reorder_point" placeholder="Reorder pt" min="0" style="width: 90px;" aria-label="Reorder point for {{ $row['name'] }}">
                                            <button class="btn btn-outline" type="submit" style="padding: 4px 10px; font-size: 12px;">
                                                <i class="fa-solid fa-plus"></i> Add category
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="text-align: center; color: var(--n-400); padding: 24px 14px;">
                                    No categories yet. Add your first category above.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- 8. Low Stock Alerts --}}
    <section class="page {{ ($activePage ?? '') === 'low-stock' ? 'active' : '' }}" id="low-stock">
        <div class="page-header page-header-with-action">
            <div>
                <h1>Low Stock Alerts</h1>
                <p>Items at or below their reorder point. Critical items have reached half that point or less.</p>
            </div>
            <button type="button" class="btn btn-outline" onclick="showPage('purchase-orders')">
                <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i> View purchase orders
            </button>
        </div>
        <div class="card">
            <div class="table-responsive">
                <table class="simple-table">
                    <thead>
                        <tr>
                            <th>Item Name</th>
                            <th>Current Qty</th>
                            <th>Reorder Point</th>
                            <th>Official Supplier</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($lowStockProducts as $low)
                            <tr>
                                <td><strong>{{ $low->name }}</strong> (<code>{{ $low->sku }}</code>)</td>
                                <td style="color: #dc2626; font-weight: 600;">{{ number_format($low->quantity) }} pcs</td>
                                <td>{{ number_format($low->reorder_point) }} pcs</td>
                                <td>
                                    @if ($low->supplier)
                                        <span class="role-badge" style="display: inline-flex; align-items: center; gap: 5px;">
                                            <i class="fa-solid fa-truck" aria-hidden="true"></i>
                                            <strong>{{ $low->supplier->name }}</strong>
                                        </span>
                                    @else
                                        <span style="color: var(--n-400); font-style: italic;">No vendor assigned</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($low->supplier)
                                        <button class="btn btn-primary" type="button" style="padding: 4px 10px; font-size: 12px;"
                                            onclick="openReorderModal(@js(['id' => $low->id, 'name' => $low->name, 'sku' => $low->sku, 'quantity' => $low->quantity, 'reorder_point' => $low->reorder_point, 'supplier' => $low->supplier->name]))"
                                            title="Choose a custom order quantity">
                                            <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i> Create order
                                        </button>
                                    @else
                                        <span class="badge badge-warning">Assign supplier</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" style="text-align: center; color: #16a34a; padding: 20px;">
                                    <i class="fa-solid fa-circle-check" style="margin-right: 6px;"></i> All items currently have sufficient stock.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- Purchase Orders --}}
    <section class="page {{ ($activePage ?? '') === 'purchase-orders' ? 'active' : '' }}" id="purchase-orders">
        <div class="page-header">
            <h1>Purchase Orders</h1>
            <p>Custom supplier order quantities. Orders do not change on-hand stock; use Stock In when a delivery arrives.</p>
        </div>
        <div class="card">
            <div class="table-responsive">
                <table class="simple-table">
                    <thead>
                        <tr><th>Created</th><th>Product</th><th>SKU</th><th>Supplier</th><th>Received / Ordered</th><th>Status</th><th>Notes</th><th>Action</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($purchaseOrders as $order)
                            <tr data-order-id="{{ $order['id'] ?? '' }}">
                                <td>{{ !empty($order['created_at']) ? \Carbon\Carbon::parse($order['created_at'])->format('M j, Y H:i') : '—' }}</td>
                                <td><strong>{{ $order['product_name'] ?? 'Inventory item' }}</strong></td>
                                <td><code>{{ $order['sku'] ?? '—' }}</code></td>
                                <td>{{ $order['supplier_name'] ?? '—' }}</td>
                                <td>{{ number_format((int) ($order['received_quantity'] ?? 0)) }} / {{ number_format((int) ($order['quantity'] ?? 0)) }}</td>
                                <td><span class="badge {{ ($order['status'] ?? 'pending') === 'received' ? 'badge-success' : (($order['status'] ?? '') === 'partial' ? 'badge-info' : 'badge-warning') }}">{{ ucfirst($order['status'] ?? 'pending') }}</span></td>
                                <td>{{ $order['notes'] ?? '—' }}</td>
                                <td>
                                    @if (($order['status'] ?? 'pending') !== 'received')
                                        <button class="btn-sm btn-outline" type="button"
                                            onclick="openStockInModal(@js(['id' => $order['id'], 'sku' => $order['sku'], 'remaining' => (int) $order['quantity'] - (int) ($order['received_quantity'] ?? 0)]))">
                                            <i class="fa-solid fa-box-open" aria-hidden="true"></i> Receive
                                        </button>
                                    @else
                                        <span class="text-muted">Complete</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" style="text-align: center; color: var(--n-400); padding: 24px;">No purchase orders yet. Create one from the Low Stock page.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- 9. Add Product Form --}}
    <section class="page {{ ($activePage ?? '') === 'add-product' ? 'active' : '' }}" id="add-product">
        <div class="page-header">
            <h1>Add Product</h1>
            <p>Add an item to the catalog and generate a ready-to-scan barcode label.</p>
        </div>
        <div class="card">
            <form method="POST" action="{{ route('products.store') }}">
                @csrf
                <div class="form-grid">
                    <div class="form-group">
                        <label for="prodName">Product Name</label>
                        <input type="text" name="name" id="prodName" placeholder="e.g. Wireless Ergonomic Mouse" value="{{ old('name') }}" required>
                    </div>
                    <div class="form-group sku-form-group">
                        <div class="sku-label-row"><label for="prodSku">SKU and barcode</label><button type="button" class="sku-generate-btn" id="generateSkuBtn"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i> Generate new</button></div>
                        <div class="sku-control"><input type="text" name="sku" id="prodSku" placeholder="Generated automatically" value="{{ old('sku') }}" maxlength="50" autocomplete="off"><span class="sku-auto-note">Unique product code</span></div>
                        <div class="barcode-preview-card"><div><strong>Barcode preview</strong><span id="newProductBarcodeStatus" aria-live="polite">A unique SKU will be assigned when this product is saved.</span></div><svg id="newProductBarcode" aria-label="Barcode preview"></svg></div>
                    </div>
                    <div class="form-group">
                        <label for="prodCategory">Category</label>
                        <select name="category" id="prodCategory" required>
                            @foreach ($categories as $cat)
                                <option value="{{ $cat }}" data-default-location="{{ $managedCategoryDefaults[strtolower($cat)]['default_location'] ?? '' }}" {{ old('category') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                            @endforeach
                        </select>
                        <p class="form-help">Need a new category? Add it under Inventory → Management.</p>
                    </div>
                    <div class="form-group">
                        <label for="prodSupplier">Supplier / Vendor</label>
                        <select name="supplier_id" id="prodSupplier">
                            <option value="">-- No Supplier Assigned --</option>
                            @foreach ($suppliers as $s)
                                <option value="{{ $s->id }}" {{ old('supplier_id') == $s->id ? 'selected' : '' }}>
                                    {{ $s->name }} ({{ $s->supplied_items }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="prodLocation">Warehouse Location</label>
                        <input type="text" name="location" id="prodLocation" placeholder="e.g. Aisle 3, Bin C" value="{{ old('location', $defaultLocation) }}">
                    </div>
                    <div class="form-group">
                        <label for="prodQty">Initial Quantity</label>
                        <input type="number" name="quantity" id="prodQty" placeholder="0" min="0" value="{{ old('quantity', 0) }}" required>
                    </div>
                    <div class="form-group">
                        <label for="prodPrice">Unit Price ({{ $currencySymbol }})</label>
                        <input type="number" name="price" id="prodPrice" step="0.01" min="0" placeholder="0.00" value="{{ old('price', '0.00') }}">
                    </div>
                </div>
                <button class="btn btn-primary" type="submit" style="margin-top: 16px;">
                    <i class="fa-solid fa-plus" style="margin-right: 6px;"></i> Save product
                </button>
            </form>
        </div>
    </section>

    {{-- 10. Suppliers Directory --}}
    <section class="page {{ ($activePage ?? '') === 'suppliers' ? 'active' : '' }}" id="suppliers">
        <div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
            <div class="page-header-text">
                <h1>Suppliers</h1>
                <p>Vendor contacts, partner directories, and supplied merchandise.</p>
            </div>
            <div class="page-header-actions">
                <button type="button" class="btn btn-outline" onclick="openEmailSuppliersModal()" {{ $suppliers->isEmpty() ? 'disabled' : '' }}>
                    <i class="fa-solid fa-envelope" aria-hidden="true"></i> Email suppliers
                </button>
                <button type="button" class="btn btn-primary" onclick="openAddSupplierModal()">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i> Add Supplier
                </button>
            </div>
        </div>
        <div class="card">
            <div class="table-responsive">
                <table class="simple-table" id="suppliersTable">
                    <thead>
                        <tr>
                            <th>Supplier Name</th>
                            <th>Contact Email</th>
                            <th>Phone</th>
                            <th>Store / Address</th>
                            <th>Owner Contact</th>
                            <th>Supplied Items</th>
                            <th style="text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($suppliers as $sup)
                            <tr data-supplier-name="{{ $sup->name }}">
                                <td><strong>{{ $sup->name }}</strong></td>
                                <td><a href="mailto:{{ $sup->email }}" style="color: var(--brand-600); text-decoration: none;">{{ $sup->email }}</a></td>
                                <td>{{ $sup->phone }}</td>
                                <td>{{ $sup->store_address ?: '—' }}</td>
                                <td>
                                    {{ $sup->owner_name ?: '—' }}
                                    @if ($sup->owner_email || $sup->owner_phone)
                                        <br><small>{{ $sup->owner_email ?: '' }}{{ $sup->owner_email && $sup->owner_phone ? ' · ' : '' }}{{ $sup->owner_phone ?: '' }}</small>
                                    @endif
                                </td>
                                <td>{{ $sup->supplied_items }}</td>
                                <td>
                                    <div class="actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="btn-sm btn-outline"
                                            onclick="openEditSupplierModal({{ json_encode([
                                                'id' => $sup->id,
                                                'name' => $sup->name,
                                                'email' => $sup->email,
                                                'phone' => $sup->phone,
                                                'supplied_items' => $sup->supplied_items,
                                                'store_address' => $sup->store_address,
                                                'owner_name' => $sup->owner_name,
                                                'owner_email' => $sup->owner_email,
                                                'owner_phone' => $sup->owner_phone,
                                            ]) }})">
                                            <i class="fa-solid fa-pen-to-square"></i> Edit
                                        </button>
                                        <form method="POST" action="{{ route('suppliers.destroy', $sup->id) }}"
                                            onsubmit="return confirm('Are you sure you want to delete supplier {{ addslashes($sup->name) }}?');"
                                            style="display: inline;">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn-sm btn-danger-sm">
                                                <i class="fa-solid fa-trash"></i> Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="text-align: center; color: var(--n-400); padding: 32px 14px;">
                                    <i class="fa-solid fa-truck" style="display: block; font-size: 24px; margin-bottom: 8px;" aria-hidden="true"></i>
                                    No suppliers registered yet. Click &ldquo;Add Supplier&rdquo; above to add your first vendor.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- 11. Reports & Analytics --}}
    <section class="page {{ ($activePage ?? '') === 'reports' ? 'active' : '' }}" id="reports">
        <div class="page-header">
            <div class="page-header-text">
                <h1>Reports & Analytics</h1>
                <p>Daily, weekly, monthly, and yearly inventory turnover, movement analysis, and category share.</p>
            </div>
        </div>

        <div class="stats-grid reports-kpis">
            <div class="stat-card">
                <div class="stat-card-icon green"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></div>
                <div>
                    <div class="stat-label" id="reportStockInLabel">Stock In · {{ $currentYear }}</div>
                    <div class="stat-value text-success" id="reportStockInValue">{{ number_format($yearStockIn) }}</div>
                    <div class="stat-sub" id="reportStockInSub">Units received this year</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-card-icon amber"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></div>
                <div>
                    <div class="stat-label" id="reportStockOutLabel">Stock Out · {{ $currentYear }}</div>
                    <div class="stat-value" id="reportStockOutValue">{{ number_format($yearStockOut) }}</div>
                    <div class="stat-sub" id="reportStockOutSub">Units dispatched this year</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-card-icon blue"><i class="fa-solid fa-heart-pulse" aria-hidden="true"></i></div>
                <div>
                    <div class="stat-label">Stock Health</div>
                    <div class="stat-value">{{ number_format($healthyPercent) }}%</div>
                    <div class="stat-sub">Products above reorder point</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-card-icon red"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i></div>
                <div>
                    <div class="stat-label">Needs Restock</div>
                    <div class="stat-value text-danger">{{ number_format($lowStockCount) }}</div>
                    <div class="stat-sub">At or below reorder point</div>
                </div>
            </div>
        </div>

        <div class="notif-tabs analytics-period-tabs" role="tablist" aria-label="Analytics period">
            <button type="button" class="notif-tab" data-analytics-period="daily" role="tab" aria-selected="false">Daily</button>
            <button type="button" class="notif-tab" data-analytics-period="weekly" role="tab" aria-selected="false">Weekly</button>
            <button type="button" class="notif-tab is-active" data-analytics-period="monthly" role="tab" aria-selected="true">Monthly</button>
            <button type="button" class="notif-tab" data-analytics-period="yearly" role="tab" aria-selected="false">Yearly</button>
        </div>

        <div class="card">
            <div class="chart-header">
                <div>
                    <h3 style="font-size: 15px; color: #0f172a; margin: 0;" id="analyticsChartTitle">Stock Movement ({{ $currentYear }})</h3>
                    <p style="font-size: 12.5px; color: var(--n-500); margin: 3px 0 0;" id="analyticsChartSub">Firestore stock-in and stock-out activity by month.</p>
                </div>
                <div class="chart-legend">
                    <div class="scale-toggle" role="group" aria-label="Chart scale">
                        <button type="button" class="scale-toggle-btn is-active" data-analytics-scale="linear" aria-pressed="true" title="Linear scale — bar heights proportional to units">Linear</button>
                        <button type="button" class="scale-toggle-btn" data-analytics-scale="log" aria-pressed="false" title="Log scale — compresses bulk movements so smaller ones stay visible">Log</button>
                    </div>
                    <div class="legend-item">
                        <span class="legend-dot legend-blue"></span>
                        <span>Stock In</span>
                    </div>
                    <div class="legend-item">
                        <span class="legend-dot legend-gray"></span>
                        <span>Stock Out</span>
                    </div>
                </div>
            </div>

            <div class="bar-chart-wrapper">
                <div class="bar-chart" id="analyticsChart">
                    @foreach ($monthlyMovements as $m)
                        @php
                            $inHeight = $maxMovementQty > 0 && $m['in'] > 0 ? max(8, round(($m['in'] / $maxMovementQty) * 100)) : 0;
                            $outHeight = $maxMovementQty > 0 && $m['out'] > 0 ? max(8, round(($m['out'] / $maxMovementQty) * 100)) : 0;
                        @endphp
                        <div class="chart-col">
                            <div class="bars-group">
                                <div class="chart-bar in" style="height: {{ $inHeight }}%;" title="{{ $m['month'] }}: Stock In {{ number_format($m['in']) }} pcs"></div>
                                <div class="chart-bar out" style="height: {{ $outHeight }}%;" title="{{ $m['month'] }}: Stock Out {{ number_format($m['out']) }} pcs"></div>
                            </div>
                            <span class="col-label">{{ $m['month'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <script type="application/json" id="analyticsData">@json($analyticsPeriods)</script>

        <div class="card">
            <h3 style="font-size: 15px; margin-bottom: 16px; color: #0f172a;">Stock Distribution by Category</h3>
            @php
                // Horizontal bars sorted largest-first; label carries both the
                // product share and the unit volume behind it.
                $categoryGroups = $products->groupBy('category')->sortByDesc(fn ($items) => $items->count());
                $totalCatProducts = max($products->count(), 1);
                $colors = ['#2563eb', '#0ea5e9', '#10b981', '#f59e0b', '#8b5cf6'];
                $colorIndex = 0;
            @endphp
            @foreach ($categoryGroups as $catName => $items)
                @php
                    $count = $items->count();
                    $pct = round(($count / $totalCatProducts) * 100);
                    $color = $colors[$colorIndex % count($colors)];
                    $colorIndex++;
                @endphp
                <div class="progress-group" style="margin-bottom: 12px;">
                    <div class="progress-header">
                        <span>{{ $catName }}</span>
                        <span><strong>{{ $pct }}%</strong> ({{ $count }} items · {{ number_format($items->sum('quantity')) }} pcs)</span>
                    </div>
                    <div class="progress-bar-bg">
                        <div class="progress-bar-fill" style="width: {{ $pct }}%; background: {{ $color }};"></div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- 11b. Notifications (OnePass inbox + ICS IMS alerts) --}}
    <section class="page {{ ($activePage ?? '') === 'notifications' ? 'active' : '' }}" id="notifications">
        <div class="page-header page-header-with-action">
            <div class="page-header-text">
                <h1>Notifications</h1>
                <p>Your OnePass inbox and ICS IMS stock alerts in one place.</p>
            </div>
            <div class="page-header-actions">
                <button type="button" class="btn btn-outline" id="notifMarkAllBtn">
                    <i class="fa-solid fa-check-double" aria-hidden="true"></i> Mark all read
                </button>
            </div>
        </div>

        <div class="notif-tabs" role="tablist" aria-label="Notification sources">
            <button type="button" class="notif-tab is-active" data-notif-tab="onepass" role="tab" aria-selected="true">
                <i class="fa-solid fa-inbox" aria-hidden="true"></i> OnePass inbox
                <span class="notif-tab-count" id="onepassNotifCount" hidden>0</span>
            </button>
            <button type="button" class="notif-tab" data-notif-tab="alerts" role="tab" aria-selected="false">
                <i class="fa-solid fa-bell" aria-hidden="true"></i> ICS IMS alerts
                <span class="notif-tab-count" id="localNotifCount" hidden>0</span>
            </button>
        </div>

        <div class="card">
            <div id="onepassNotifPane">
                <div class="notif-page-list" id="onepassNotifList">
                    <div class="notif-empty"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>Loading your OnePass inbox…</span></div>
                </div>
                <p class="form-help" id="onepassNotifNote">Delivered to your verified OnePass account. Stock alerts are also sent to OnePass when enabled by an administrator.</p>
            </div>

            <div id="localNotifPane" hidden>
                <div class="notif-filter-chips" id="localNotifFilters" role="group" aria-label="Filter alerts">
                    <button type="button" class="notif-chip is-active" data-notif-filter="all">All</button>
                    <button type="button" class="notif-chip" data-notif-filter="unread">Unread</button>
                    <button type="button" class="notif-chip" data-notif-filter="critical">Critical</button>
                    <button type="button" class="notif-chip" data-notif-filter="low">Low stock</button>
                    <button type="button" class="notif-chip" data-notif-filter="movement">Movements</button>
                    <button type="button" class="notif-chip" data-notif-filter="system">Automations</button>
                </div>
                <div class="notif-page-list" id="localNotifList">
                    <div class="notif-empty"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>Loading alerts…</span></div>
                </div>
            </div>
        </div>
    </section>

    {{-- 12. Settings --}}
    <section class="page {{ ($activePage ?? '') === 'settings' ? 'active' : '' }}" id="settings">
        <div class="page-header">
            <h1>Settings</h1>
            <p>Configure your workspace display and inventory preferences.</p>
        </div>
        <div class="card">
            <div class="settings-identity-note" role="note">
                <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                <span>Display name and email change only how your account appears in ICS IMS. Your verified OnePass identity is managed by your campus account.</span>
            </div>
            <form method="POST" action="{{ route('settings.update') }}">
                @csrf
                <h3 class="settings-section-title">Account display</h3>
                <p class="settings-section-copy">These details apply to your current signed-in session only.</p>
                <div class="form-grid settings-form-grid">
                    <div class="form-group">
                        <label for="settingAdminName">Your display name</label>
                        <input type="text" name="admin_name" id="settingAdminName" value="{{ session('admin_name', 'Administrator') }}" required>
                    </div>
                    <div class="form-group">
                        <label for="settingAdminEmail">Your display email</label>
                        <input type="email" name="admin_email" id="settingAdminEmail" value="{{ session('admin_email', 'admin@inventory.local') }}" required>
                    </div>
                </div>
                <h3 class="settings-section-title settings-section-title-workspace">Workspace inventory defaults</h3>
                <p class="settings-section-copy">Saved to Firestore and shared across signed-in sessions.</p>
                <div class="form-grid settings-form-grid">
                    <div class="form-group">
                        <label for="currencySelect">Default Currency</label>
                        <select name="currency" id="currencySelect" required>
                            <option value="USD ($)" {{ $currency === 'USD ($)' ? 'selected' : '' }}>USD ($)</option>
                            <option value="EUR (€)" {{ $currency === 'EUR (€)' ? 'selected' : '' }}>EUR (€)</option>
                            <option value="GBP (£)" {{ $currency === 'GBP (£)' ? 'selected' : '' }}>GBP (£)</option>
                            <option value="PHP (₱)" {{ $currency === 'PHP (₱)' ? 'selected' : '' }}>PHP (₱)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="lowStockThreshold">Default Low Stock Alert Threshold</label>
                        <input type="number" name="low_stock_threshold" id="lowStockThreshold" value="{{ $lowStockThreshold }}" min="1" max="1000" required>
                        <small class="form-help">Applies across the workspace to products using the default reorder point. Early warning is 2× this value; critical stock is half the product reorder point.</small>
                    </div>
                    <div class="form-group">
                        <label for="defaultLocation">Default Stock Location</label>
                        <input type="text" name="default_location" id="defaultLocation" value="{{ $defaultLocation }}" maxlength="100" required>
                        <small class="form-help">Used when new products are saved without a specific aisle, shelf, or bin.</small>
                    </div>
                </div>
                <h3 class="settings-section-title settings-section-title-workspace">Automations &amp; scheduling</h3>
                <p class="settings-section-copy">Scheduled jobs that keep alerts and restocking on time. Changes apply to the whole workspace.</p>
                <div class="automation-list">
                    <div class="automation-row">
                        <span class="automation-copy">
                            <strong><i class="fa-solid fa-calendar-day" aria-hidden="true"></i> Daily low-stock digest</strong>
                            <small>At 08:00 — a notification summarizing critical, low-stock, and approaching items plus today's movements.</small>
                        </span>
                        <input type="hidden" name="daily_digest_enabled" value="0">
                        <input type="checkbox" name="daily_digest_enabled" value="1" id="dailyDigestEnabled" {{ ($dailyDigestEnabled ?? true) ? 'checked' : '' }} aria-label="Daily low-stock digest">
                    </div>
                    <div class="automation-row">
                        <span class="automation-copy">
                            <strong><i class="fa-solid fa-robot" aria-hidden="true"></i> Auto-create purchase orders</strong>
                            <small>At 08:05 — for critical-stock products with a supplier and no open order, a restock purchase order is created automatically.</small>
                        </span>
                        <input type="hidden" name="auto_reorder_enabled" value="0">
                        <input type="checkbox" name="auto_reorder_enabled" value="1" id="autoReorderEnabled" {{ ($autoReorderEnabled ?? false) ? 'checked' : '' }} aria-label="Auto-create purchase orders">
                    </div>
                    <div class="automation-row">
                        <span class="automation-copy">
                            <strong><i class="fa-solid fa-box-open" aria-hidden="true"></i> Stale-stock alerts</strong>
                            <small>Mondays at 08:10 — flags products that have not moved in 30 days.</small>
                        </span>
                        <input type="hidden" name="stale_stock_alerts_enabled" value="0">
                        <input type="checkbox" name="stale_stock_alerts_enabled" value="1" id="staleStockAlertsEnabled" {{ ($staleStockAlertsEnabled ?? true) ? 'checked' : '' }} aria-label="Stale-stock alerts">
                    </div>
                </div>
                <button class="btn btn-primary" type="submit">
                    <i class="fa-solid fa-floppy-disk" style="margin-right: 6px;"></i> Save System Settings
                </button>
            </form>
        </div>
    </section>

    {{-- Edit Product Modal Dialog --}}
    <div class="modal" id="editProductModal" role="dialog" aria-modal="true" aria-labelledby="editProductModalTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="editProductModalTitle">
                    <i class="fa-solid fa-pen-to-square" style="color: #2563eb; margin-right: 6px;"></i> Edit Product
                </h3>
                <button type="button" class="modal-close" onclick="closeEditProductModal()" aria-label="Close dialog">&times;</button>
            </div>
            <form id="editProductForm" method="POST" action="">
                @csrf
                @method('PUT')
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="editProdName">Product Name</label>
                            <input type="text" name="name" id="editProdName" required>
                        </div>
                        <div class="form-group">
                            <label for="editProdSku">SKU Code</label>
                            <input type="text" name="sku" id="editProdSku" required>
                        </div>
                        <div class="form-group">
                            <label for="editProdCategory">Category</label>
                            <select name="category" id="editProdCategory" required>
                                @foreach ($categories as $cat)
                                    <option value="{{ $cat }}">{{ $cat }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="editProdSupplier">Supplier / Vendor</label>
                            <select name="supplier_id" id="editProdSupplier">
                                <option value="">-- No Supplier Assigned --</option>
                                @foreach ($suppliers as $s)
                                    <option value="{{ $s->id }}">{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="editProdLocation">Warehouse Location</label>
                            <input type="text" name="location" id="editProdLocation" placeholder="e.g. Aisle 3, Bin B">
                        </div>
                        <div class="form-group">
                            <label for="editProdQty">Quantity (pcs)</label>
                            <input type="number" name="quantity" id="editProdQty" min="0" required>
                        </div>
                        <div class="form-group">
                            <label for="editProdPrice">Unit Price ({{ $currencySymbol }})</label>
                            <input type="number" name="price" id="editProdPrice" step="0.01" min="0">
                        </div>
                        <div class="form-group">
                            <input type="hidden" name="reorder_point_custom" value="0">
                            <label for="editProdReorderPoint">Reorder Point</label>
                            <input type="number" name="reorder_point" id="editProdReorderPoint" min="0">
                            <label class="checkbox-label" for="editProdCustomReorderPoint">
                                <input type="checkbox" name="reorder_point_custom" id="editProdCustomReorderPoint" value="1">
                                Use a custom reorder point for this product
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeEditProductModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-check" style="margin-right: 6px;"></i> Update Product
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Add Supplier Modal Dialog --}}
    <div class="modal" id="addSupplierModal" role="dialog" aria-modal="true" aria-labelledby="addSupplierModalTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="addSupplierModalTitle">
                    <i class="fa-solid fa-truck" style="color: #2563eb; margin-right: 6px;"></i> Register New Supplier
                </h3>
                <button type="button" class="modal-close" onclick="closeAddSupplierModal()" aria-label="Close dialog">&times;</button>
            </div>
            <form method="POST" action="{{ route('suppliers.store') }}">
                @csrf
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group" style="grid-column: 1 / -1;">
                            <label for="addSupplierName">Supplier / Vendor Name</label>
                            <input type="text" name="name" id="addSupplierName" placeholder="e.g. Nexus Logistics Corp." required>
                        </div>
                        <div class="form-group">
                            <label for="addSupplierEmail">Contact Email</label>
                            <input type="email" name="email" id="addSupplierEmail" placeholder="vendor@nexus.com" required>
                        </div>
                        <div class="form-group">
                            <label for="addSupplierPhone">Phone Number</label>
                            <input type="text" name="phone" id="addSupplierPhone" placeholder="+1 (555) 012-3456" required>
                        </div>
                        <div class="form-group" style="grid-column: 1 / -1;">
                            <label for="addSupplierStoreAddress">Store / Business Address</label>
                            <input type="text" name="store_address" id="addSupplierStoreAddress" maxlength="500" placeholder="Street, city, and delivery location">
                        </div>
                        <div class="form-group">
                            <label for="addSupplierOwnerName">Owner Contact Name</label>
                            <input type="text" name="owner_name" id="addSupplierOwnerName" maxlength="255" placeholder="Owner or primary contact">
                        </div>
                        <div class="form-group">
                            <label for="addSupplierOwnerEmail">Owner Contact Email</label>
                            <input type="email" name="owner_email" id="addSupplierOwnerEmail" maxlength="255" placeholder="owner@example.com">
                        </div>
                        <div class="form-group">
                            <label for="addSupplierOwnerPhone">Owner Contact Phone</label>
                            <input type="text" name="owner_phone" id="addSupplierOwnerPhone" maxlength="50" placeholder="Direct contact number">
                        </div>
                        <div class="form-group" style="grid-column: 1 / -1;">
                            <label for="addSupplierItems">Supplied Items / Product Lines</label>
                            <input type="text" name="supplied_items" id="addSupplierItems" placeholder="e.g. Cables, Adapters, Keyboards" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeAddSupplierModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-check" style="margin-right: 6px;"></i> Save Supplier
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Edit Supplier Modal Dialog --}}
    <div class="modal" id="editSupplierModal" role="dialog" aria-modal="true" aria-labelledby="editSupplierModalTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="editSupplierModalTitle">
                    <i class="fa-solid fa-pen-to-square" style="color: #2563eb; margin-right: 6px;"></i> Edit Supplier Details
                </h3>
                <button type="button" class="modal-close" onclick="closeEditSupplierModal()" aria-label="Close dialog">&times;</button>
            </div>
            <form id="editSupplierForm" method="POST" action="">
                @csrf
                @method('PUT')
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group" style="grid-column: 1 / -1;">
                            <label for="editSupplierName">Supplier Name</label>
                            <input type="text" name="name" id="editSupplierName" required>
                        </div>
                        <div class="form-group">
                            <label for="editSupplierEmail">Contact Email</label>
                            <input type="email" name="email" id="editSupplierEmail" required>
                        </div>
                        <div class="form-group">
                            <label for="editSupplierPhone">Phone Number</label>
                            <input type="text" name="phone" id="editSupplierPhone" required>
                        </div>
                        <div class="form-group" style="grid-column: 1 / -1;">
                            <label for="editSupplierStoreAddress">Store / Business Address</label>
                            <input type="text" name="store_address" id="editSupplierStoreAddress" maxlength="500">
                        </div>
                        <div class="form-group">
                            <label for="editSupplierOwnerName">Owner Contact Name</label>
                            <input type="text" name="owner_name" id="editSupplierOwnerName" maxlength="255">
                        </div>
                        <div class="form-group">
                            <label for="editSupplierOwnerEmail">Owner Contact Email</label>
                            <input type="email" name="owner_email" id="editSupplierOwnerEmail" maxlength="255">
                        </div>
                        <div class="form-group">
                            <label for="editSupplierOwnerPhone">Owner Contact Phone</label>
                            <input type="text" name="owner_phone" id="editSupplierOwnerPhone" maxlength="50">
                        </div>
                        <div class="form-group" style="grid-column: 1 / -1;">
                            <label for="editSupplierItems">Supplied Items</label>
                            <input type="text" name="supplied_items" id="editSupplierItems" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeEditSupplierModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-check" style="margin-right: 6px;"></i> Update Supplier
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal" id="stockInModal" role="dialog" aria-modal="true" aria-labelledby="stockInModalTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="stockInModalTitle"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i> Record stock received</h3>
                <button type="button" class="modal-close" onclick="closeStockInModal()" aria-label="Close dialog">&times;</button>
            </div>
            <form method="POST" action="{{ route('stock.in') }}">
                @csrf
                <div class="modal-body">
                    <input type="hidden" name="purchase_order_id" id="stockInPurchaseOrderId" value="{{ old('purchase_order_id') }}">
                    <div class="form-group stock-scan-field">
                        <label for="stockInBarcodeScan"><i class="fa-solid fa-barcode" aria-hidden="true"></i> Scan or search existing product</label>
                        <div class="stock-scan-row">
                            <input type="text" id="stockInBarcodeScan" placeholder="Search by name or SKU, scan, or enter an exact SKU…" autocomplete="off">
                            <button type="button" class="stock-camera-btn" data-open-camera data-camera-target="stockInBarcodeScan">
                                <i class="fa-solid fa-camera" aria-hidden="true"></i> Camera
                            </button>
                            <span class="scan-status" id="stockInScanStatus" aria-live="polite"></span>
                        </div>
                    </div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="stockInSku">Product</label>
                            <select name="sku" id="stockInSku" required>
                                <option value="" disabled selected>Select a product to receive...</option>
                                @foreach ($products as $p)
                                    <option value="{{ $p->sku }}" {{ old('sku') === $p->sku ? 'selected' : '' }}>
                                        {{ $p->sku }} — {{ $p->name }} (Current: {{ $p->quantity }} pcs)
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="stockInQty">Quantity Received</label>
                            <input type="number" name="quantity" id="stockInQty" min="1" value="{{ old('quantity') }}" placeholder="e.g. 50" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="stockInNotes">Supplier / PO reference and receiving notes</label>
                        <textarea name="notes" id="stockInNotes" maxlength="255" rows="3" placeholder="e.g. Supplier shipment PO-8841">{{ old('notes') }}</textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeStockInModal()">Cancel</button>
                    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-check" aria-hidden="true"></i> Record receipt</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal" id="reorderModal" role="dialog" aria-modal="true" aria-labelledby="reorderModalTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="reorderModalTitle"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i> Create purchase order</h3>
                <button type="button" class="modal-close" onclick="closeReorderModal()" aria-label="Close dialog">&times;</button>
            </div>
            <form id="reorderForm" method="POST" action="">
                @csrf
                <div class="modal-body">
                    <p class="purchase-order-product" id="reorderProductName"></p>
                    <p class="purchase-order-supplier">Supplier: <strong id="reorderSupplierName"></strong></p>
                    <p class="form-help" id="reorderInventorySummary"></p>
                    <div class="form-group">
                        <label for="reorderQuantity">Custom order quantity</label>
                        <input type="number" name="quantity" id="reorderQuantity" min="1" max="1000000" required>
                    </div>
                    <div class="form-group">
                        <label for="reorderNotes">Order notes (optional)</label>
                        <textarea name="notes" id="reorderNotes" maxlength="1000" rows="3" placeholder="Delivery date, packaging, or special instructions"></textarea>
                    </div>
                    <p class="form-help">Creating an order does not change stock levels. Record a Stock In transaction when the delivery arrives.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeReorderModal()">Cancel</button>
                    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Save purchase order</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal" id="editCategoryModal" role="dialog" aria-modal="true" aria-labelledby="editCategoryModalTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="editCategoryModalTitle"><i class="fa-solid fa-pen" aria-hidden="true"></i> Edit category</h3>
                <button type="button" class="modal-close" onclick="closeEditCategoryModal()" aria-label="Close dialog">&times;</button>
            </div>
            <form id="editCategoryForm" method="POST" action="">
                @csrf
                @method('PUT')
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="editCategoryName">Category Name</label>
                            <input type="text" name="name" id="editCategoryName" maxlength="80" required>
                        </div>
                        <div class="form-group">
                            <label for="editCategoryLocation">Default Location</label>
                            <input type="text" name="default_location" id="editCategoryLocation" placeholder="Workspace default: {{ $defaultLocation }}" maxlength="120">
                        </div>
                        <div class="form-group">
                            <label for="editCategoryReorderPoint">Default Reorder Point</label>
                            <input type="number" name="reorder_point" id="editCategoryReorderPoint" placeholder="Workspace default: {{ $lowStockThreshold }}" min="0">
                        </div>
                    </div>
                    <p class="form-help">Renaming a category also updates every product in it. Products that use a custom reorder point keep their own value.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeEditCategoryModal()">Cancel</button>
                    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-check" aria-hidden="true"></i> Save category</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal" id="emailSuppliersModal" role="dialog" aria-modal="true" aria-labelledby="emailSuppliersModalTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="emailSuppliersModalTitle"><i class="fa-solid fa-envelope" aria-hidden="true"></i> Email suppliers</h3>
                <button type="button" class="modal-close" onclick="closeEmailSuppliersModal()" aria-label="Close dialog">&times;</button>
            </div>
            <form method="POST" action="{{ route('suppliers.email') }}">
                @csrf
                @php
                    // Mirrors SupplierController::mailConfigurationError() so the
                    // composer can say up front whether delivery is configured.
                    $mailMember = session('onepass_user');
                    $mailReplyTo = is_array($mailMember) ? ($mailMember['email'] ?? null) : null;
                    $mailFromAddress = (string) config('mail.from.address', '');
                    $mailFromDomain = strtolower((string) substr(strrchr($mailFromAddress, '@') ?: '', 1));
                    $mailMailer = (string) config('mail.default', '');
                    $mailKeyMissing = ($mailMailer === 'resend' && empty(config('services.resend.key')))
                        || ($mailMailer === 'postmark' && empty(config('services.postmark.key')))
                        || (in_array($mailMailer, ['ses', 'ses-v2'], true) && (empty(config('services.ses.key')) || empty(config('services.ses.secret'))));
                    $mailDeliveryConfigured = ! in_array($mailMailer, ['', 'log', 'array'], true)
                        && ! $mailKeyMissing
                        && ! in_array($mailFromDomain, ['', 'example.com', 'example.net', 'example.org', 'example.test', 'localhost'], true);
                @endphp
                <div class="modal-body">
                    @if ($mailDeliveryConfigured)
                        <p class="form-help">
                            Sent from {{ $mailFromAddress }} via {{ $mailMailer }}.
                            @if ($mailReplyTo)
                                Replies go to your ICS member email ({{ $mailReplyTo }}).
                            @endif
                        </p>
                    @else
                        <p class="form-help" role="note">
                            Email delivery is not configured on this deployment yet (mailer: {{ $mailMailer !== '' ? $mailMailer : 'not set' }}), so sending is refused instead of pretending to deliver.
                            An administrator must set the mail transport in the server environment — e.g. <code>MAIL_MAILER=resend</code> with <code>RESEND_API_KEY</code> and a provider-verified <code>MAIL_FROM_ADDRESS</code> (domain verified via SPF/DKIM).
                        </p>
                    @endif
                    <div class="form-group">
                        <label for="emailRecipientMode">Recipients</label>
                        <select name="send_to_all" id="emailRecipientMode">
                            <option value="1">All suppliers</option>
                            <option value="0">Selected suppliers</option>
                        </select>
                    </div>
                    <fieldset class="supplier-email-choices" id="emailSupplierChoices" hidden>
                        <legend>Select suppliers (each receives a separate email)</legend>
                        @foreach ($suppliers as $supplier)
                            @if ($supplier->email)
                                <label class="supplier-email-choice">
                                    <input type="checkbox" name="supplier_ids[]" value="{{ $supplier->id }}">
                                    <span>{{ $supplier->name }} <small>{{ $supplier->email }}</small></span>
                                </label>
                            @endif
                        @endforeach
                    </fieldset>
                    <div class="form-group">
                        <label for="emailSubject">Subject</label>
                        <input type="text" name="subject" id="emailSubject" maxlength="255" value="{{ old('subject') }}" required>
                    </div>
                    <div class="form-group">
                        <label for="emailBody">Message</label>
                        <textarea name="body" id="emailBody" rows="7" maxlength="5000" required>{{ old('body') }}</textarea>
                    </div>
                    <p class="form-help">Messages are delivered individually, so supplier email addresses are not shared with other recipients.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeEmailSuppliersModal()">Cancel</button>
                    <button class="btn btn-primary" type="submit" @disabled(! $mailDeliveryConfigured) @if (! $mailDeliveryConfigured) title="Email delivery is not configured on this deployment yet" @endif><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Send email</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal" id="criticalStockModal" role="dialog" aria-modal="true" aria-labelledby="criticalStockModalTitle"
        data-auto-open="{{ ($activePage ?? '') === 'dashboard' && $criticalStockCount > 0 ? 'true' : 'false' }}">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="criticalStockModalTitle"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Critical stock needs attention</h3>
                <button type="button" class="modal-close" onclick="closeCriticalStockModal()" aria-label="Close dialog">&times;</button>
            </div>
            <div class="modal-body">
                <p>{{ $criticalStockCount }} product(s) have reached half their reorder point or less. Restock promptly to avoid running out.</p>
                <ul class="critical-stock-list">
                    @foreach ($criticalStockProducts as $product)
                        <li>
                            <span><strong>{{ $product->name }}</strong> — {{ number_format($product->quantity) }} pcs left</span>
                            @if ($product->supplier)
                                <button type="button" class="btn-sm btn-outline"
                                    onclick="closeCriticalStockModal(); openReorderModal(@js(['id' => $product->id, 'name' => $product->name, 'sku' => $product->sku, 'quantity' => $product->quantity, 'reorder_point' => $product->reorder_point, 'supplier' => $product->supplier->name]))">
                                    Create restock order
                                </button>
                            @else
                                <button type="button" class="btn-sm btn-outline" onclick="closeCriticalStockModal(); showPage('products')">Assign supplier first</button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeCriticalStockModal()">Dismiss</button>
                <button type="button" class="btn btn-primary" onclick="closeCriticalStockModal(); showPage('low-stock')">View restock actions</button>
            </div>
        </div>
    </div>

    <dialog class="barcode-dialog" id="barcodeDialog" aria-labelledby="barcodeDialogTitle">
        <div class="barcode-dialog-head">
            <div><p class="barcode-dialog-kicker">PRODUCT LABEL</p><h2 id="barcodeDialogTitle">Barcode label</h2></div>
            <button type="button" class="modal-close" id="closeBarcodeDialog" aria-label="Close barcode dialog">&times;</button>
        </div>
        <div class="barcode-label">
            <strong class="barcode-label-name" id="barcodeProductName"></strong>
            <svg id="barcodeLabelSvg" aria-label="Product barcode"></svg>
            <code id="barcodeLabelSku"></code>
        </div>
        <div class="barcode-dialog-actions"><button type="button" class="btn btn-outline" id="cancelBarcodeDialog">Close</button><button type="button" class="btn btn-primary" id="printBarcodeBtn"><i class="fa-solid fa-print" aria-hidden="true"></i> Print label</button></div>
    </dialog>

    <dialog class="camera-scanner-dialog" id="cameraScannerDialog" aria-labelledby="cameraScannerTitle">
        <div class="camera-scanner-content">
            <div class="camera-scanner-header">
                <div>
                    <p class="barcode-dialog-kicker">BARCODE SCANNER</p>
                    <h2 id="cameraScannerTitle">Scan product barcode</h2>
                </div>
                <button type="button" class="modal-close" id="closeCameraScanner" aria-label="Close camera scanner">&times;</button>
            </div>
            <label class="camera-device-field" for="cameraScannerDevice" hidden>
                Camera
                <select id="cameraScannerDevice"></select>
            </label>
            <div class="camera-video-frame">
                <video id="cameraScannerVideo" autoplay playsinline muted></video>
                <span class="camera-scan-guide" aria-hidden="true"></span>
            </div>
            <p class="camera-scanner-status" id="cameraScannerStatus" role="status" aria-live="polite">
                Allow camera access and hold a barcode inside the frame.
            </p>
            <p class="form-help">Camera access requires HTTPS (or localhost). You can also use a handheld scanner or enter the SKU.</p>
            <div class="camera-scanner-actions">
                <button type="button" class="btn btn-outline" id="cancelCameraScanner">Close scanner</button>
            </div>
        </div>
    </dialog>

@endsection
