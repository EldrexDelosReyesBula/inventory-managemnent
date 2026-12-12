<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Services\FirestoreStore;
use App\Services\InventorySettings;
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

    public function purchaseOrders(Request $request): View
    {
        return $this->renderView($request, 'purchase-orders');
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
        $inventorySettings = app(InventorySettings::class);
        $workspaceSettings = $inventorySettings->get($firestore);
        $currency = $workspaceSettings['currency'];
        $lowStockThreshold = $workspaceSettings['low_stock_threshold'];
        $suppliers = collect($firestore->all('suppliers'))->map(function (array $row): Supplier {
            $supplier = new Supplier();
            $supplier->forceFill($row);
            $supplier->setAttribute('id', $row['id']);
            return $supplier;
        });
        $supplierById = $suppliers->keyBy(fn (Supplier $supplier) => (string) $supplier->id);
        $products = collect($firestore->all('products'))->map(function (array $row) use ($supplierById, $inventorySettings, $lowStockThreshold): Product {
            $row['reorder_point_custom'] = array_key_exists('reorder_point_custom', $row)
                ? (bool) $row['reorder_point_custom']
                : (int) ($row['reorder_point'] ?? 10) !== 10;
            $row['reorder_point'] = $inventorySettings->reorderPoint($row, $lowStockThreshold);
            $row['critical_stock_threshold'] = $inventorySettings->criticalThreshold($row['reorder_point']);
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
        $criticalStockProducts = $products->filter(fn (Product $p) => $p->isCriticalStock())->values();
        $nearStockProducts = $products->filter(fn (Product $p) => ! $p->isLowStock() && $p->quantity <= $p->reorder_point * 2)->values();
        $attentionProducts = $products->filter(fn (Product $p) => $p->quantity <= $p->reorder_point * 2)
            ->sortBy('quantity')->values();

        // Bilang ng mga pumasok na units ngayong araw
        $movements = collect($firestore->all('stock_movements'))->map(function (array $row) use ($products): StockMovement {
            $movement = new StockMovement();
            $movement->forceFill($row);
            $movement->setAttribute('id', $row['id']);
            $movement->setRelation('product', $products->firstWhere('id', $row['product_id'] ?? null));
            return $movement;
        })->sortByDesc('created_at')->values();
        $purchaseOrders = collect($firestore->all('purchase_orders'))
            ->sortByDesc('created_at')
            ->values();
        $stockInToday = $movements->filter(fn (StockMovement $movement) => $movement->type === 'in'
            && $movement->created_at && Carbon::parse($movement->created_at)->isToday())->sum('quantity');

        // Pinakahuling 8 stock movement transactions
        $recentMovements = $movements->take(8);

        $currencySymbol = match ($currency) {
            'EUR (€)' => '€',
            'GBP (£)' => '£',
            'PHP (₱)' => '₱',
            default => '$',
        };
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

        // Admin analytics: last-7-days activity, today's totals, and stock health.
        $dailyMovements = collect(range(6, 0))->map(function (int $daysAgo) use ($movements) {
            $date = now()->subDays($daysAgo);

            return [
                'label' => $date->format('D'),
                'date' => $date->format('M j'),
                'is_today' => $daysAgo === 0,
                'in' => (int) $movements->filter(fn ($item) => $item->type === 'in' && $item->created_at
                    && Carbon::parse($item->created_at)->isSameDay($date))->sum('quantity'),
                'out' => (int) $movements->filter(fn ($item) => $item->type === 'out' && $item->created_at
                    && Carbon::parse($item->created_at)->isSameDay($date))->sum('quantity'),
            ];
        });
        $maxDailyQty = max(1, (int) $dailyMovements->max(fn ($d) => max($d['in'], $d['out'])));
        $stockOutToday = (int) $movements->filter(fn (StockMovement $movement) => $movement->type === 'out'
            && $movement->created_at && Carbon::parse($movement->created_at)->isToday())->sum('quantity');
        $movementsTodayCount = (int) $movements->filter(fn (StockMovement $movement) => $movement->created_at
            && Carbon::parse($movement->created_at)->isToday())->count();
        $healthyCount = (int) $products->reject(fn (Product $p) => $p->isLowStock())->count();
        $healthyPercent = $totalItems > 0 ? (int) round(($healthyCount / $totalItems) * 100) : 100;
        $yearStockIn = (int) $monthlyMovements->sum('in');
        $yearStockOut = (int) $monthlyMovements->sum('out');
        $analyticsPeriods = $this->analyticsPeriods($movements);

        // Managed categories (Inventory > Management) merged with whatever
        // categories products already carry, for dropdowns and the overview
        // table. The managed fetch is best-effort: if it fails, product-derived
        // categories still render instead of breaking the whole page.
        try {
            $managedCategories = collect($firestore->all('categories'));
        } catch (\Throwable $exception) {
            report($exception);
            $managedCategories = collect();
        }
        $managedCategories = $managedCategories
            ->filter(fn (array $row): bool => trim((string) ($row['name'] ?? '')) !== '')
            ->sortBy('name')
            ->values();
        $managedByLower = $managedCategories->keyBy(
            fn (array $row): string => strtolower(trim((string) $row['name']))
        );
        $managedCategoryDefaults = $managedByLower->map(fn (array $row): array => [
            'default_location' => $row['default_location'] ?? null,
            'reorder_point' => $row['reorder_point'] ?? null,
        ])->all();

        $categories = $products->pluck('category')->unique()->filter()->values()
            ->merge($managedCategories->pluck('name'))
            ->unique(fn (string $name): string => strtolower(trim($name)))
            ->values();
        if ($categories->isEmpty()) {
            $categories = collect(['Electronics', 'Accessories', 'Office Supplies', 'Hardware']);
        }

        // Rows for the Management table: managed categories (even with zero
        // products) plus product-only categories not yet managed.
        $productsByLowerCategory = $products->groupBy(
            fn (Product $product): string => strtolower(trim((string) ($product->category ?? '')))
        );
        $categoryOverview = $managedByLower->map(function (array $row, string $lower) use ($productsByLowerCategory, $lowStockThreshold): array {
            $items = $productsByLowerCategory->get($lower, collect());

            return [
                'name' => trim((string) $row['name']),
                'managed_id' => (string) ($row['id'] ?? ''),
                'products_count' => $items->count(),
                'total_units' => (int) $items->sum('quantity'),
                'default_location' => $row['default_location'] ?? null,
                'reorder_point' => $row['reorder_point'] ?? $lowStockThreshold,
                'reorder_point_is_default' => ! isset($row['reorder_point']),
            ];
        })->values();
        foreach ($productsByLowerCategory as $lower => $items) {
            if ($lower === '' || $managedByLower->has($lower)) {
                continue;
            }
            $categoryOverview->push([
                'name' => (string) $items->first()->category,
                'managed_id' => null,
                'products_count' => $items->count(),
                'total_units' => (int) $items->sum('quantity'),
                'default_location' => null,
                'reorder_point' => $lowStockThreshold,
                'reorder_point_is_default' => true,
            ]);
        }
        $categoryOverview = $categoryOverview->sortBy('name')->values();

        return view('inventory', [
            'activePage'        => $activePage,
            'products'          => $products,
            'recentProducts'    => $recentProducts,
            'suppliers'         => $suppliers,
            'totalItems'        => $totalItems,
            'totalQuantity'     => $totalQuantity,
            'lowStockCount'     => $lowStockCount,
            'lowStockProducts'  => $lowStockProducts,
            'criticalStockCount' => $criticalStockProducts->count(),
            'criticalStockProducts' => $criticalStockProducts,
            'nearStockCount' => $nearStockProducts->count(),
            'nearStockProducts' => $nearStockProducts,
            'attentionProducts' => $attentionProducts,
            'stockInToday'      => $stockInToday,
            'recentMovements'   => $recentMovements,
            'purchaseOrders'    => $purchaseOrders,
            'currency'          => $currency,
            'currencySymbol'    => $currencySymbol,
            'lowStockThreshold' => $lowStockThreshold,
            'defaultLocation'   => $workspaceSettings['default_location'],
            'dailyDigestEnabled' => $workspaceSettings['daily_digest_enabled'],
            'autoReorderEnabled' => $workspaceSettings['auto_reorder_enabled'],
            'staleStockAlertsEnabled' => $workspaceSettings['stale_stock_alerts_enabled'],
            'monthlyMovements'  => $monthlyMovements,
            'maxMovementQty'    => $maxMovementQty,
            'dailyMovements'    => $dailyMovements,
            'maxDailyQty'       => $maxDailyQty,
            'stockOutToday'     => $stockOutToday,
            'movementsTodayCount' => $movementsTodayCount,
            'healthyPercent'    => $healthyPercent,
            'yearStockIn'       => $yearStockIn,
            'yearStockOut'      => $yearStockOut,
            'analyticsPeriods'  => $analyticsPeriods,
            'currentYear'       => $currentYear,
            'categories'        => $categories,
            'managedCategories' => $managedCategories,
            'managedCategoryDefaults' => $managedCategoryDefaults,
            'categoryOverview'  => $categoryOverview,
        ]);
    }

    /**
     * Analytics datasets for the Reports period switcher
     * (daily / weekly / monthly / yearly; monthly is the default view).
     * Every bucket exists even when empty, so a new day/week/year always
     * gets its own bar instead of accumulating into the current period.
     *
     * @return array<string, array<string, mixed>>
     */
    private function analyticsPeriods(iterable $movements): array
    {
        $events = [];
        foreach ($movements as $movement) {
            if (empty($movement->created_at)) {
                continue;
            }
            try {
                $date = Carbon::parse($movement->created_at);
            } catch (\Throwable) {
                continue;
            }
            $events[] = ['date' => $date, 'type' => $movement->type, 'qty' => (int) $movement->quantity];
        }

        $sum = function (callable $inBucket) use ($events): array {
            $in = 0;
            $out = 0;
            foreach ($events as $event) {
                if (! $inBucket($event['date'])) {
                    continue;
                }
                if ($event['type'] === 'in') {
                    $in += $event['qty'];
                } elseif ($event['type'] === 'out') {
                    $out += $event['qty'];
                }
            }

            return ['in' => $in, 'out' => $out];
        };

        $dataset = function (string $title, string $subtitle, string $periodLabel, array $buckets) use ($sum): array {
            $mapped = array_map(function (array $bucket) use ($sum): array {
                $totals = $sum($bucket['match']);

                return ['label' => $bucket['label'], 'title' => $bucket['title'], 'in' => $totals['in'], 'out' => $totals['out']];
            }, $buckets);

            return [
                'title' => $title,
                'subtitle' => $subtitle,
                'period_label' => $periodLabel,
                'total_in' => (int) array_sum(array_column($mapped, 'in')),
                'total_out' => (int) array_sum(array_column($mapped, 'out')),
                'max' => max(1, (int) max(array_map(fn (array $b): int => max($b['in'], $b['out']), $mapped ?: [['in' => 0, 'out' => 0]]))),
                'buckets' => $mapped,
            ];
        };

        $today = now()->startOfDay();

        $dailyBuckets = [];
        for ($i = 29; $i >= 0; $i--) {
            $day = $today->copy()->subDays($i);
            $dailyBuckets[] = [
                'label' => $day->format('d'),
                'title' => $day->format('M j, Y'),
                'match' => fn (Carbon $date): bool => $date->isSameDay($day),
            ];
        }

        $weeklyBuckets = [];
        for ($i = 11; $i >= 0; $i--) {
            $start = $today->copy()->subWeeks($i)->startOfWeek(Carbon::MONDAY);
            $end = $start->copy()->addWeek();
            $weeklyBuckets[] = [
                'label' => $start->format('M j'),
                'title' => 'Week of '.$start->format('M j, Y'),
                'match' => fn (Carbon $date): bool => $date->gte($start) && $date->lt($end),
            ];
        }

        $monthlyBuckets = [];
        for ($month = 1; $month <= 12; $month++) {
            $monthlyBuckets[] = [
                'label' => Carbon::create(now()->year, $month, 1)->format('M'),
                'title' => Carbon::create(now()->year, $month, 1)->format('F Y'),
                'match' => fn (Carbon $date): bool => $date->year === now()->year && $date->month === $month,
            ];
        }

        $minEventYear = $events !== [] ? (int) min(array_map(fn (array $e): int => $e['date']->year, $events)) : now()->year;
        $startYear = min($minEventYear, now()->year - 4);
        $yearlyBuckets = [];
        for ($year = $startYear; $year <= now()->year; $year++) {
            $yearlyBuckets[] = [
                'label' => (string) $year,
                'title' => (string) $year,
                'match' => fn (Carbon $date): bool => $date->year === $year,
            ];
        }

        return [
            'daily' => $dataset('Stock Movement — last 30 days', 'Firestore stock-in and stock-out activity by day.', 'Last 30 days', $dailyBuckets),
            'weekly' => $dataset('Stock Movement — last 12 weeks', 'Firestore stock-in and stock-out activity by week (Mon–Sun).', 'Last 12 weeks', $weeklyBuckets),
            'monthly' => $dataset('Stock Movement ('.now()->year.')', 'Firestore stock-in and stock-out activity by month.', (string) now()->year, $monthlyBuckets),
            'yearly' => $dataset('Stock Movement by year', 'Firestore stock-in and stock-out activity by calendar year.', $startYear.'–'.now()->year, $yearlyBuckets),
        ];
    }
}
