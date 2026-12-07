<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Services\FirestoreStore;
use Carbon\Carbon;

/**
 * Class InventoryController
 *
 * FILE OVERVIEW:
 * Ito ang central hub o dashboard controller ng buong inventory system.
 * Dito kinakalkula ang lahat ng real-time statistics:
 * - Kabuuang bilang ng mga produkto at kabuuang bilang ng units sa bodega.
 * - Bilang ng mga low-stock alerts.
 * - Dami ng stock-in transactions ngayong araw.
 * - Buwanang takbo ng stock movements para sa visual charts.
 * - Dynamic listahan ng mga suppliers at categories.
 *
 * KAILAN ITO TINATAWAG:
 * - Kapag binuksan ang main dashboard (`GET /` o `GET /dashboard`).
 * - Kapag binuksan ang full overview (`GET /inventory`).
 * - Tinatawag din ito bilang helper service ng ibang controllers (ProductController,
 *   StockController, SupplierController, etc.) para mag-render ng iisang blade view.
 */
class InventoryController extends Controller
{
    /**
     * Ipinapakita ang dashboard kasama ang real-time statistics cards at recent activities.
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request): View
    {
        return $this->renderView($request, 'dashboard');
    }

    /**
     * Ipinapakita ang Inventory Overview view kasama ang buong listahan ng items at locations.
     *
     * @param Request $request
     * @return View
     */
    public function overview(Request $request): View
    {
        return $this->renderView($request, 'inventory');
    }

    /**
     * Helper Method: Naglo-load ng real dynamic datasets mula sa Firestore
     * at ipinapasa ang mga ito sa Blade template para ma-render sa UI.
     *
     * @param Request $request
     * @param string $activePage - Ang tab na dapat naka-activate sa navigation
     * @return View
     */
    public function renderView(Request $request, string $activePage = 'dashboard', ?FirestoreStore $firestore = null): View
    {
        $firestore ??= app(FirestoreStore::class);
        $suppliers = collect($firestore->all('suppliers'))->map(function (array $row): Supplier {
            $supplier = new Supplier();
            $supplier->forceFill($row);
            $supplier->setAttribute('id', $row['id']);
            return $supplier;
        });
        $supplierById = $suppliers->keyBy(fn (Supplier $supplier) => (string) $supplier->id);
        $products = collect($firestore->all('products'))->map(function (array $row) use ($supplierById): Product {
            $product = new Product();
            $product->forceFill($row);
            $product->setAttribute('id', $row['id']);
            $product->setRelation('supplier', $supplierById->get((string) ($row['supplier_id'] ?? '')));
            return $product;
        })->sortBy('name')->values();
        $recentProducts = $products->sortByDesc('created_at')->take(6)->values();

        // Kalkulahin ang kabuuang bilang ng produkto at kabuuang piraso sa bodega
        $totalItems = $products->count();
        $totalQuantity = $products->sum('quantity');

        // Hanapin ang mga produktong mababa na sa safety threshold (low stock)
        $lowStockProducts = $products->filter(fn (Product $p) => $p->isLowStock());
        $lowStockCount = $lowStockProducts->count();

        // Bilang ng mga pumasok na units ngayong araw
        $movements = collect($firestore->all('stock_movements'))->map(function (array $row) use ($products): StockMovement {
            $movement = new StockMovement();
            $movement->forceFill($row);
            $movement->setAttribute('id', $row['id']);
            $movement->setRelation('product', $products->firstWhere('id', $row['product_id'] ?? null));
            return $movement;
        })->sortByDesc('created_at')->values();
        $stockInToday = $movements->filter(fn (StockMovement $movement) => $movement->type === 'in'
            && $movement->created_at && Carbon::parse($movement->created_at)->isToday())->sum('quantity');

        // Pinakahuling 8 stock movement transactions
        $recentMovements = $movements->take(8);

        // Currency at threshold preferences mula sa session
        $currency = session('inventory_currency', 'USD ($)');
        $currencySymbol = match ($currency) {
            'EUR (€)' => '€',
            'GBP (£)' => '£',
            'PHP (₱)' => '₱',
            default => '$',
        };
        $lowStockThreshold = session('inventory_low_stock_threshold', 10);

        // Buwanang aggregate ng stock movements para sa kasalukuyang taon (Real Database Data)
        $currentYear = now()->year;
        $monthlyMovements = collect(range(1, 12))->map(function (int $month) use ($currentYear, $movements) {
            $inUnits = $movements->filter(fn ($item) => $item->type === 'in' && $item->created_at
                && Carbon::parse($item->created_at)->year === $currentYear && Carbon::parse($item->created_at)->month === $month)->sum('quantity');

            $outUnits = $movements->filter(fn ($item) => $item->type === 'out' && $item->created_at
                && Carbon::parse($item->created_at)->year === $currentYear && Carbon::parse($item->created_at)->month === $month)->sum('quantity');

            $monthLabel = \Carbon\Carbon::create($currentYear, $month, 1)->format('M');

            return [
                'month'     => $monthLabel,
                'month_num' => $month,
                'in'        => $inUnits,
                'out'       => $outUnits,
            ];
        });

        // Pinakamataas na dami ng movement para magamit na basehan sa percentage height ng chart bars
        $maxMovementQty = max(1, (int) $monthlyMovements->max(fn ($m) => max($m['in'], $m['out'])));

        // Kumuha ng mga natatanging kategorya mula sa catalog para sa dynamic dropdowns
        $categories = $products->pluck('category')->unique()->filter()->values();
        if ($categories->isEmpty()) {
            $categories = collect(['Electronics', 'Accessories', 'Office Supplies', 'Hardware']);
        }

        return view('inventory', [
            'activePage'        => $activePage,
            'products'          => $products,
            'recentProducts'    => $recentProducts,
            'suppliers'         => $suppliers,
            'totalItems'        => $totalItems,
            'totalQuantity'     => $totalQuantity,
            'lowStockCount'     => $lowStockCount,
            'lowStockProducts'  => $lowStockProducts,
            'stockInToday'      => $stockInToday,
            'recentMovements'   => $recentMovements,
            'currency'          => $currency,
            'currencySymbol'    => $currencySymbol,
            'lowStockThreshold' => $lowStockThreshold,
            'monthlyMovements'  => $monthlyMovements,
            'maxMovementQty'    => $maxMovementQty,
            'currentYear'       => $currentYear,
            'categories'        => $categories,
        ]);
    }
}
