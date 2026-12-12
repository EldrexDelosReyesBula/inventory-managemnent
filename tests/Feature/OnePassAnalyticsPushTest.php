<?php

namespace Tests\Feature;

use App\Services\FirestoreStore;
use App\Services\InventorySettings;
use App\Services\OnePassAnalyticsService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class OnePassAnalyticsPushTest extends TestCase
{
    private function firestore(): Mockery\MockInterface
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->with('settings', 'system')->andReturn(['low_stock_threshold' => 10]);
        $firestore->shouldReceive('all')->with('products')->andReturn([
            ['id' => 'p1', 'quantity' => 5, 'reorder_point' => 10],
            ['id' => 'p2', 'quantity' => 15, 'reorder_point' => 10],
            ['id' => 'p3', 'quantity' => 100, 'reorder_point' => 10],
        ]);
        $firestore->shouldReceive('all')->with('suppliers')->andReturn([
            ['id' => 's1', 'name' => 'Vendor'],
        ]);
        $firestore->shouldReceive('all')->with('stock_movements')->andReturn([
            ['type' => 'in', 'quantity' => 10, 'created_at' => now()->toISOString()],
            ['type' => 'out', 'quantity' => 3, 'created_at' => now()->toISOString()],
            ['type' => 'in', 'quantity' => 20, 'created_at' => now()->subDay()->toISOString()],
        ]);
        $firestore->shouldReceive('all')->with('purchase_orders')->andReturn([
            ['id' => 'o1', 'status' => 'pending'],
            ['id' => 'o2', 'status' => 'completed'],
        ]);

        return $firestore;
    }

    private function configureAnalytics(): void
    {
        config([
            'services.onepass.base_url' => 'https://onepass.test',
            'services.onepass.analytics.enabled' => true,
            'services.onepass.analytics.access_token' => 'op_srv_test',
            'services.onepass.analytics.app_id' => 'op_client_123',
        ]);
    }

    public function test_push_analytics_sends_aggregate_metrics_only(): void
    {
        $this->configureAnalytics();
        Http::fake(['https://onepass.test/api/v1/admin/analytics/push' => Http::response([], 201)]);

        $result = app(OnePassAnalyticsService::class)->pushAnalytics($this->firestore(), new InventorySettings());

        $this->assertSame('sent', $result['status']);
        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), '/api/v1/admin/analytics/push')) {
                return false;
            }
            if ($request->header('Authorization')[0] !== 'Bearer op_srv_test') {
                return false;
            }
            if ($request['app_id'] !== 'op_client_123' || count($request['metrics']) > 25) {
                return false;
            }
            $metrics = collect($request['metrics'])->keyBy('key');
            $serialized = json_encode($request['metrics']);

            return $metrics['total_products']['value'] === 3
                && $metrics['low_stock_alerts']['value'] === 1
                && $metrics['low_stock_alerts']['alert_level'] === 'warning'
                && $metrics['critical_restocks']['value'] === 1
                && $metrics['critical_restocks']['alert_level'] === 'critical'
                && $metrics['approaching_reorder']['value'] === 1
                && $metrics['stock_in_today']['value'] === 10
                && $metrics['stock_out_today']['value'] === 3
                && $metrics['suppliers_active']['value'] === 1
                && $metrics['purchase_orders_open']['value'] === 1
                && $metrics['system_status']['value'] === 'online'
                && ! str_contains($serialized, 'Vendor')
                && ! str_contains($serialized, '@');
        });
    }

    public function test_push_is_skipped_without_a_service_token(): void
    {
        $this->configureAnalytics();
        config(['services.onepass.analytics.access_token' => null]);
        Http::fake();

        $result = app(OnePassAnalyticsService::class)->pushAnalytics($this->firestore(), new InventorySettings());

        $this->assertSame(['status' => 'skipped', 'reason' => 'not_configured'], $result);
        Http::assertNothingSent();
    }

    public function test_artisan_command_pushes_analytics(): void
    {
        $this->configureAnalytics();
        Http::fake(['https://onepass.test/api/v1/admin/analytics/push' => Http::response([], 201)]);
        $this->app->instance(FirestoreStore::class, $this->firestore());

        $this->assertSame(0, Artisan::call('onepass:push-analytics'));
        Http::assertSentCount(1);
    }
}
