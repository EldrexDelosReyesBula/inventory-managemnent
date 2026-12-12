<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * OnePass Admin analytics / health / CardShell publishing.
 *
 * Pushes aggregate inventory metrics to the OnePass Admin Dashboard
 * (POST /api/v1/admin/analytics/push, /api/v1/admin/health/push,
 * POST /api/v1/admin/cardshell/register). Aggregates only — never
 * product names, SKUs, emails, or any personal data (OnePass rejects
 * privacy-violating metric values with 422).
 */
class OnePassAnalyticsService
{
    /**
     * Build the CardShell/analytics metric snapshot from Firestore data.
     *
     * @return array<int, array{key:string,label:string,value:mixed,type:string,trend?:string,alert_level?:string}>
     */
    public function metrics(FirestoreStore $firestore, InventorySettings $settings): array
    {
        $threshold = $settings->get($firestore)['low_stock_threshold'];
        $products = collect($firestore->all('products'));
        $suppliers = collect($firestore->all('suppliers'));
        $movements = collect($firestore->all('stock_movements'));
        $purchaseOrders = collect($firestore->all('purchase_orders'));

        $low = 0;
        $critical = 0;
        $approaching = 0;
        foreach ($products as $product) {
            $reorderPoint = $settings->reorderPoint($product, $threshold);
            $quantity = (int) ($product['quantity'] ?? 0);
            if ($quantity <= $settings->criticalThreshold($reorderPoint)) {
                $critical++;
            }
            if ($quantity <= $reorderPoint) {
                $low++;
            } elseif ($quantity <= $reorderPoint * 2) {
                $approaching++;
            }
        }

        $sumToday = fn (string $type, bool $today): int => (int) $movements
            ->filter(function (array $movement) use ($type, $today): bool {
                if (($movement['type'] ?? null) !== $type || empty($movement['created_at'])) {
                    return false;
                }
                try {
                    $date = Carbon::parse($movement['created_at']);
                } catch (\Throwable) {
                    return false;
                }

                return $today ? $date->isToday() : $date->isYesterday();
            })
            ->sum(fn (array $movement): int => (int) ($movement['quantity'] ?? 0));

        $stockInToday = $sumToday('in', true);
        $stockInYesterday = $sumToday('in', false);
        $trend = null;
        if ($stockInYesterday > 0) {
            $diff = round((($stockInToday - $stockInYesterday) / $stockInYesterday) * 100);
            $trend = ($diff >= 0 ? '+' : '').$diff.'% vs yesterday';
        }

        $openOrders = (int) $purchaseOrders->filter(function (array $order): bool {
            $status = strtolower((string) ($order['status'] ?? 'pending'));

            return ! in_array($status, ['completed', 'received', 'delivered', 'cancelled', 'canceled'], true);
        })->count();

        $totalUnits = (int) $products->sum(fn (array $p): int => (int) ($p['quantity'] ?? 0));

        $metrics = [
            ['key' => 'system_status', 'label' => 'System status', 'value' => 'online', 'type' => 'status', 'alert_level' => 'normal'],
            ['key' => 'total_products', 'label' => 'Total products', 'value' => $products->count(), 'type' => 'number'],
            ['key' => 'total_units', 'label' => 'Total units in stock', 'value' => $totalUnits, 'type' => 'number'],
            ['key' => 'low_stock_alerts', 'label' => 'Low stock alerts', 'value' => $low, 'type' => 'number', 'alert_level' => $low > 0 ? 'warning' : 'normal'],
            ['key' => 'critical_restocks', 'label' => 'Critical restocks', 'value' => $critical, 'type' => 'number', 'alert_level' => $critical > 0 ? 'critical' : 'normal'],
            ['key' => 'approaching_reorder', 'label' => 'Approaching reorder', 'value' => $approaching, 'type' => 'number', 'alert_level' => $approaching > 0 ? 'info' : 'normal'],
            ['key' => 'stock_in_today', 'label' => 'Stock in today', 'value' => $stockInToday, 'type' => 'number', 'alert_level' => 'normal'],
            ['key' => 'stock_out_today', 'label' => 'Stock out today', 'value' => $sumToday('out', true), 'type' => 'number', 'alert_level' => 'normal'],
            ['key' => 'suppliers_active', 'label' => 'Active suppliers', 'value' => $suppliers->count(), 'type' => 'number'],
            ['key' => 'purchase_orders_open', 'label' => 'Open purchase orders', 'value' => $openOrders, 'type' => 'number', 'alert_level' => $openOrders > 0 ? 'info' : 'normal'],
        ];

        if ($trend !== null) {
            $metrics[6]['trend'] = $trend;
        }

        // OnePass accepts at most 25 metrics per push.
        return array_slice($metrics, 0, 25);
    }

    /**
     * Push the analytics snapshot. Returns a small result array:
     * ['status' => 'sent'|'skipped'|'failed', 'reason' => ..., 'http_status' => ...]
     */
    public function pushAnalytics(FirestoreStore $firestore, InventorySettings $settings, bool $force = false): array
    {
        $guard = $this->guard($force);
        if ($guard !== null) {
            return $guard;
        }

        try {
            $metrics = $this->metrics($firestore, $settings);
        } catch (\Throwable $e) {
            logger()->warning('OnePass analytics snapshot could not be built.', ['error' => $e->getMessage()]);

            return ['status' => 'failed', 'reason' => 'snapshot_failed'];
        }

        return $this->post('/api/v1/admin/analytics/push', [
            'app_id' => $this->appId(),
            'metrics' => $metrics,
            'timestamp' => now()->toISOString(),
        ]);
    }

    /**
     * Push a lightweight health snapshot. Firestore reachability is really
     * checked so a degraded widget points at the real problem.
     */
    public function pushHealth(FirestoreStore $firestore, bool $force = false): array
    {
        $guard = $this->guard($force);
        if ($guard !== null) {
            return $guard;
        }

        $started = microtime(true);
        $firestoreOk = true;
        try {
            $firestore->all('products');
        } catch (\Throwable) {
            $firestoreOk = false;
        }

        return $this->post('/api/v1/admin/health/push', [
            'app_id' => $this->appId(),
            'status' => $firestoreOk ? 'online' : 'degraded',
            'services' => [
                'laravel' => 'ok',
                'firestore' => $firestoreOk ? 'ok' : 'down',
            ],
            'latency_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }

    /**
     * Register the fixed-layout CardShell card (starts pending;
     * an administrator approves/orders it at OnePass /admin/cardshell).
     */
    public function registerCard(bool $force = false): array
    {
        $guard = $this->guard($force);
        if ($guard !== null) {
            return $guard;
        }

        return $this->post('/api/v1/admin/cardshell/register', [
            'app_id' => $this->appId(),
            'key' => 'inventory-overview',
            'title' => 'Inventory Overview',
            'details_type' => 'modal',
        ]);
    }

    private function guard(bool $force): ?array
    {
        if (! $force && ! config('services.onepass.analytics.enabled')) {
            return ['status' => 'skipped', 'reason' => 'analytics_disabled'];
        }
        if (! $this->token() || ! $this->appId()) {
            return ['status' => 'skipped', 'reason' => 'not_configured'];
        }

        return null;
    }

    private function post(string $path, array $payload): array
    {
        $baseUrl = rtrim((string) config('services.onepass.base_url'), '/');

        try {
            $response = Http::withToken((string) $this->token())
                ->acceptJson()
                ->asJson()
                ->timeout(8)
                ->post($baseUrl.$path, $payload);

            if ($response->successful()) {
                return ['status' => 'sent', 'http_status' => $response->status()];
            }

            logger()->warning('OnePass admin push was rejected.', [
                'path' => $path,
                'status' => $response->status(),
            ]);

            return ['status' => 'failed', 'reason' => 'http_'.$response->status(), 'http_status' => $response->status()];
        } catch (\Throwable $e) {
            logger()->warning('OnePass admin push could not be delivered.', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return ['status' => 'failed', 'reason' => 'request_failed'];
        }
    }

    private function token(): ?string
    {
        $token = config('services.onepass.analytics.access_token');

        return $token ? (string) $token : null;
    }

    private function appId(): ?string
    {
        $appId = config('services.onepass.analytics.app_id');

        return $appId ? (string) $appId : null;
    }
}
