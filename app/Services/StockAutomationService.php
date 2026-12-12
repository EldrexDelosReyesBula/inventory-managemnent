<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Scheduled inventory automations (all gated by workspace settings):
 *  - daily low-stock digest notification
 *  - auto purchase orders for critical-stock products with a supplier
 *  - stale-stock alerts for products not moved in 30 days
 * Results surface as Stockroom notifications (local + bell/panel).
 */
class StockAutomationService
{
    /** @return array<string, mixed> */
    public function dailyDigest(FirestoreStore $firestore, InventorySettings $settings): array
    {
        $workspace = $settings->get($firestore);
        if (! ($workspace['daily_digest_enabled'] ?? true)) {
            return ['status' => 'skipped', 'reason' => 'daily_digest_disabled'];
        }

        $counts = $this->stockCounts($firestore, $settings, $workspace['low_stock_threshold']);
        $movements = collect($firestore->all('stock_movements'));
        $movementsToday = (int) $movements->filter(fn (array $m): bool => $this->parseDate($m['created_at'] ?? null)?->isToday())->count();

        if ($counts['low'] + $counts['critical'] === 0 && $movementsToday === 0) {
            return ['status' => 'skipped', 'reason' => 'nothing_to_report'] + $counts + ['movements_today' => $movementsToday];
        }

        $firestore->create('notifications', [
            'type' => 'daily_digest',
            'icon' => 'fa-calendar-day',
            'colour' => $counts['critical'] > 0 ? 'danger' : 'warning',
            'title' => 'Daily stock digest',
            'body' => "{$counts['critical']} critical, {$counts['low']} low-stock, {$counts['approaching']} approaching; {$movementsToday} movement(s) today.",
            'page' => 'notifications',
            'critical_count' => $counts['critical'],
            'low_count' => $counts['low'],
            'approaching_count' => $counts['approaching'],
            'movements_today' => $movementsToday,
            'created_at' => now()->toISOString(),
            'read_at' => null,
        ]);

        return ['status' => 'sent'] + $counts + ['movements_today' => $movementsToday];
    }

    /** @return array<string, mixed> */
    public function autoReorder(FirestoreStore $firestore, InventorySettings $settings): array
    {
        $workspace = $settings->get($firestore);
        if (! ($workspace['auto_reorder_enabled'] ?? false)) {
            return ['status' => 'skipped', 'reason' => 'auto_reorder_disabled', 'created' => 0];
        }

        $threshold = $workspace['low_stock_threshold'];
        $suppliers = collect($firestore->all('suppliers'))->keyBy('id');
        $openProductIds = collect($firestore->all('purchase_orders'))
            ->reject(fn (array $o): bool => in_array(strtolower((string) ($o['status'] ?? 'pending')), ['received', 'completed', 'cancelled', 'canceled'], true))
            ->pluck('product_id')
            ->map(fn ($id): string => (string) $id)
            ->flip();

        $created = 0;
        $names = [];
        foreach (collect($firestore->all('products')) as $product) {
            $reorderPoint = $settings->reorderPoint($product, $threshold);
            $quantity = (int) ($product['quantity'] ?? 0);
            if ($quantity > $settings->criticalThreshold($reorderPoint)) {
                continue;
            }
            $supplierId = (string) ($product['supplier_id'] ?? '');
            $supplier = $supplierId !== '' ? $suppliers->get($supplierId) : null;
            if (! $supplier || $openProductIds->has((string) ($product['id'] ?? ''))) {
                continue;
            }

            $orderQuantity = max(1, ($reorderPoint * 2) - $quantity);
            $firestore->create('purchase_orders', [
                'product_id' => (string) $product['id'],
                'product_name' => (string) ($product['name'] ?? ''),
                'sku' => (string) ($product['sku'] ?? ''),
                'supplier_id' => $supplierId,
                'supplier_name' => (string) ($supplier['name'] ?? ''),
                'quantity' => $orderQuantity,
                'notes' => 'Auto-created by scheduling (critical stock).',
                'status' => 'pending',
                'created_at' => now()->toISOString(),
                'updated_at' => now()->toISOString(),
            ]);
            $created++;
            $names[] = (string) ($product['name'] ?? 'Item');
        }

        if ($created > 0) {
            $firestore->create('notifications', [
                'type' => 'auto_reorder',
                'icon' => 'fa-clipboard-list',
                'colour' => 'info',
                'title' => "Auto reorder: {$created} purchase order(s) created",
                'body' => 'Created for: '.implode(', ', array_slice($names, 0, 5)).($created > 5 ? ', and more' : ''),
                'page' => 'purchase-orders',
                'created_count' => $created,
                'created_at' => now()->toISOString(),
                'read_at' => null,
            ]);
        }

        return ['status' => 'sent', 'created' => $created];
    }

    /** @return array<string, mixed> */
    public function staleStock(FirestoreStore $firestore, InventorySettings $settings): array
    {
        $workspace = $settings->get($firestore);
        if (! ($workspace['stale_stock_alerts_enabled'] ?? true)) {
            return ['status' => 'skipped', 'reason' => 'stale_stock_disabled', 'stale' => 0];
        }

        $cutoff = now()->subDays(30);
        $lastMovementAt = [];
        foreach (collect($firestore->all('stock_movements')) as $movement) {
            $date = $this->parseDate($movement['created_at'] ?? null);
            $productId = (string) ($movement['product_id'] ?? '');
            if ($date && $productId !== '' && (! isset($lastMovementAt[$productId]) || $date->gt($lastMovementAt[$productId]))) {
                $lastMovementAt[$productId] = $date;
            }
        }

        $stale = collect($firestore->all('products'))
            ->filter(function (array $product) use ($lastMovementAt, $cutoff): bool {
                $id = (string) ($product['id'] ?? '');
                $last = $lastMovementAt[$id] ?? $this->parseDate($product['created_at'] ?? null);

                return $last !== null && $last->lt($cutoff);
            })
            ->values();

        if ($stale->isEmpty()) {
            return ['status' => 'skipped', 'reason' => 'nothing_stale', 'stale' => 0];
        }

        $names = $stale->pluck('name')->filter()->take(5)->implode(', ');
        $firestore->create('notifications', [
            'type' => 'stale_stock',
            'icon' => 'fa-box-open',
            'colour' => 'warning',
            'title' => "Stale stock: {$stale->count()} product(s) not moved in 30 days",
            'body' => $names.($stale->count() > 5 ? ', and more' : ''),
            'page' => 'notifications',
            'stale_count' => $stale->count(),
            'created_at' => now()->toISOString(),
            'read_at' => null,
        ]);

        return ['status' => 'sent', 'stale' => $stale->count()];
    }

    /** @return array{low:int, critical:int, approaching:int} */
    private function stockCounts(FirestoreStore $firestore, InventorySettings $settings, int $threshold): array
    {
        $counts = ['low' => 0, 'critical' => 0, 'approaching' => 0];
        foreach (collect($firestore->all('products')) as $product) {
            $reorderPoint = $settings->reorderPoint($product, $threshold);
            $quantity = (int) ($product['quantity'] ?? 0);
            if ($quantity <= $settings->criticalThreshold($reorderPoint)) {
                $counts['critical']++;
            }
            if ($quantity <= $reorderPoint) {
                $counts['low']++;
            } elseif ($quantity <= $reorderPoint * 2) {
                $counts['approaching']++;
            }
        }

        return $counts;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
