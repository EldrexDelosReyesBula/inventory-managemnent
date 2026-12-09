<?php

namespace Tests\Feature;

use App\Http\Controllers\NotificationController;
use App\Services\FirestoreStore;
use App\Services\InventorySettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class InventoryAlertTest extends TestCase
{
    public function test_default_threshold_has_early_low_and_critical_alert_tiers(): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()->with('settings', 'system')->andReturn([
            'currency' => 'USD ($)',
            'low_stock_threshold' => 10,
        ]);
        $firestore->shouldReceive('all')->once()->with('products')->andReturn([
            ['id' => 'warning', 'name' => 'Warning item', 'quantity' => 20, 'reorder_point' => 10, 'reorder_point_custom' => false],
            ['id' => 'low', 'name' => 'Low item', 'quantity' => 10, 'reorder_point' => 10, 'reorder_point_custom' => false],
            ['id' => 'critical', 'name' => 'Critical item', 'quantity' => 5, 'reorder_point' => 10, 'reorder_point_custom' => false],
            ['id' => 'safe', 'name' => 'Safe item', 'quantity' => 21, 'reorder_point' => 10, 'reorder_point_custom' => false],
        ]);
        $firestore->shouldReceive('all')->once()->with('stock_movements')->andReturn([]);
        $firestore->shouldReceive('all')->once()->with('notifications')->andReturn([]);

        $response = app(NotificationController::class)->index($firestore, new InventorySettings());
        $notifications = collect($response->getData(true)['notifications'])->keyBy('type');

        $this->assertSame('Plan a reorder: Warning item', $notifications['approaching_low_stock']['title']);
        $this->assertSame('Low stock: Low item', $notifications['low_stock']['title']);
        $this->assertSame('Critical stock: Critical item', $notifications['critical_stock']['title']);
        $this->assertCount(3, $notifications);
    }

    public function test_stock_out_crossing_critical_boundary_sends_critical_onepass_alert(): void
    {
        config([
            'services.onepass.base_url' => 'https://onepass.test',
            'services.onepass.notifications.enabled' => true,
            'services.onepass.notifications.access_token' => 'server-token',
        ]);
        Http::fake([
            'https://onepass.test/api/v1/notifications/send' => Http::response([], 201),
        ]);

        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()->with('settings', 'system')->andReturn([
            'low_stock_threshold' => 10,
        ]);
        $firestore->shouldReceive('all')->once()->with('products')->andReturn([[
            'id' => 'product-1',
            'name' => 'Critical item',
            'sku' => 'CRITICAL-1',
            'quantity' => 20,
            'reorder_point' => 10,
            'reorder_point_custom' => false,
        ]]);
        $firestore->shouldReceive('recordMovement')
            ->once()
            ->with(
                Mockery::on(fn (array $product): bool => $product['quantity'] === 5),
                Mockery::type('array'),
                null,
                Mockery::on(fn (array $notification): bool => $notification['type'] === 'critical_stock'
                    && $notification['read_at'] === null)
            );
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('stock.out'), ['sku' => 'CRITICAL-1', 'quantity' => 15])
            ->assertRedirect(route('stock.index'))
            ->assertSessionHas('success');

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/v1/notifications/send')
            && $request['title'] === 'Restock now: Critical item'
            && str_contains($request['body'], 'Critical stock: 5 pcs remain'));
    }

    public function test_stock_out_crossing_early_warning_boundary_sends_onepass_alert(): void
    {
        config([
            'services.onepass.base_url' => 'https://onepass.test',
            'services.onepass.notifications.enabled' => true,
            'services.onepass.notifications.access_token' => 'server-token',
        ]);
        Http::fake([
            'https://onepass.test/api/v1/notifications/send' => Http::response([], 201),
        ]);

        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()->with('settings', 'system')->andReturn([
            'low_stock_threshold' => 10,
        ]);
        $firestore->shouldReceive('all')->once()->with('products')->andReturn([[
            'id' => 'product-1',
            'name' => 'Warning item',
            'sku' => 'WARNING-1',
            'quantity' => 30,
            'reorder_point' => 10,
            'reorder_point_custom' => false,
        ]]);
        $firestore->shouldReceive('recordMovement')->once();
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('stock.out'), ['sku' => 'WARNING-1', 'quantity' => 10])
            ->assertRedirect(route('stock.index'))
            ->assertSessionHas('success');

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/v1/notifications/send')
            && $request['title'] === 'Plan a reorder: Warning item'
            && str_contains($request['body'], 'low-stock threshold is 10'));
    }
}
