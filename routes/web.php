<?php

use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\OnePassAuthController;
use App\Http\Controllers\OnePassWebhookController;
use App\Http\Controllers\PublicDocsController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\OnePassNotificationsController;
use App\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Consolidated RESTful web routes for the inventory management system.
| All endpoints map to dedicated controllers following PSR-12 and Laravel
| best practices.
|
*/

// Lightweight uptime ping for UptimeRobot — no page rendering, no database
// work; pointing the monitor here keeps the free Render instance awake
// without rendering the login/dashboard pages on every check.
Route::get('/ping', fn () => response()->json([
    'status' => 'ok',
    'service' => 'ics-ims',
    'time' => now()->toISOString(),
])->header('Cache-Control', 'no-store'))->name('health.ping');
Route::get('/healthz', fn () => response()->json([
    'status' => 'ok',
    'service' => 'ics-ims',
    'time' => now()->toISOString(),
])->header('Cache-Control', 'no-store'))->name('health.z');

// Public documentation (member-facing guides only; no sign-in required).
Route::get('/docs', [PublicDocsController::class, 'index'])->name('docs.index');
Route::get('/docs/{slug}', [PublicDocsController::class, 'show'])->name('docs.show')->where('slug', '[a-z0-9-]+');

Route::get('/login', [OnePassAuthController::class, 'login'])->name('login');
Route::get('/auth/onepass', [OnePassAuthController::class, 'redirect'])->name('onepass.redirect');
Route::get('/auth/onepass/callback', [OnePassAuthController::class, 'callback'])->name('onepass.callback');
Route::post('/logout', [OnePassAuthController::class, 'logout'])->name('logout')->middleware('onepass.auth');

// Signed OnePass webhooks (HMAC-verified in the controller; no session/CSRF).
Route::post('/webhooks/onepass', [OnePassWebhookController::class, 'handle'])->name('onepass.webhook');

Route::middleware('onepass.auth')->group(function (): void {
// Dashboard & General Overview
Route::get('/', [InventoryController::class, 'index'])->name('inventory.index');
Route::get('/dashboard', [InventoryController::class, 'index'])->name('dashboard');
Route::get('/inventory', [InventoryController::class, 'overview'])->name('inventory.overview');

// Managed product categories (Inventory > Management page)
Route::get('/inventory/manage', [CategoryController::class, 'index'])->name('categories.index');
Route::post('/inventory/categories', [CategoryController::class, 'store'])->name('categories.store');
Route::put('/inventory/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
Route::delete('/inventory/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

// Spreadsheet export (registered before /products/{product})
Route::get('/products/export.xlsx', [ExportController::class, 'products'])->name('products.export');
Route::post('/products/export.xlsx', [ExportController::class, 'products'])->name('products.export.post');

// Product Management
Route::get('/products', [ProductController::class, 'index'])->name('products.index');
Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
Route::post('/products', [ProductController::class, 'store'])->name('products.store');
Route::get('/products/lookup/{sku}', [ProductController::class, 'lookup'])->name('products.lookup');
Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');

// Stock Movements & Audits
Route::get('/stock', [StockController::class, 'index'])->name('stock.index');
Route::post('/stock/in', [StockController::class, 'stockIn'])->name('stock.in');
Route::post('/stock/out', [StockController::class, 'stockOut'])->name('stock.out');
Route::post('/stock/{product}/reorder', [StockController::class, 'reorder'])->name('stock.reorder');
Route::get('/purchase-orders', [InventoryController::class, 'purchaseOrders'])->name('purchase-orders.index');

// Suppliers
Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
Route::post('/suppliers/email', [SupplierController::class, 'email'])->name('suppliers.email');
Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');

// Reports & Analytics
Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');

// Settings
Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');

// Notifications JSON feed (for topbar panel + dedicated notifications page)
Route::get('/api/notifications', [NotificationController::class, 'index'])->name('notifications.index');
Route::post('/api/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

// OnePass inbox proxy (member's OnePass notifications, via session token)
Route::get('/api/onepass/notifications', [OnePassNotificationsController::class, 'index'])->name('onepass.notifications.index');
Route::post('/api/onepass/notifications/{notification}/read', [OnePassNotificationsController::class, 'markRead'])->name('onepass.notifications.read');

// System-wide live search (topbar + stock SKU fields)
Route::get('/api/search', [SearchController::class, 'index'])->name('search.index');
});
