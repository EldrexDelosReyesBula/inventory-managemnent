<?php

namespace Tests\Feature;

use App\Services\FirestoreStore;
use App\Services\InventorySettings;
use App\Services\StockAutomationService;
use Illuminate\Support\Facades\Artisan;
use Mockery;
use Tests\TestCase;

class StockAutomationsTest extends TestCase
{
    /** @var array<int, array{0:string, 1:array}> */
    private array $created = [];

    private function firestore(array $settings, array $products, array $movements = [], array $orders = [], array $suppliers = []): Mockery\MockInterface
    {
        $this->created = [];
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->with('settings', 'system')->andReturn($settings);
        $firestore->shouldReceive('all')->with('products')->andReturn($products);
        $firestore->shouldReceive('all')->with('stock_movements')->andReturn($movements);
        $firestore->shouldReceive('all')->with('purchase_orders')->andReturn($orders);
        $firestore->shouldReceive('all')->with('suppliers')->andReturn($suppliers);
        $firestore->shouldReceive('create')->andReturnUsing(function (string $collection, array $data) {
            $this->created[] = [$collection, $data];

            return ['id' => 'created-id'] + $data;
        });

        return $firestore;
    }

    private function baseSettings(array $overrides = []): array
    {
        return $overrides + [
            'currency' => 'USD ($)',
            'low_stock_threshold' => 10,
            'default_location' => 'Main warehouse',
            'daily_digest_enabled' => true,
            'auto_reorder_enabled' => false,
            'stale_stock_alerts_enabled' => true,
        ];
    }

    public function test_daily_digest_creates_notification_when_critical_stock_exists(): void
    {
        $firestore = $this->firestore($this->baseSettings(), [
            ['id' => 'p1', 'name' => 'Widget', 'sku' => 'SKU-1', 'quantity' => 2, 'reorder_point' => 10],
        ]);

        $result = app(StockAutomationService::class)->dailyDigest($firestore, new InventorySettings());

        $this->assertSame('sent', $result['status']);
        $this->assertSame(1, $result['critical']);
        $this->assertCount(1, $this->created);
        $this->assertSame('notifications', $this->created[0][0]);
        $this->assertSame('daily_digest', $this->created[0][1]['type']);
        $this->assertSame('fa-calendar-day', $this->created[0][1]['icon']);
    }

    public function test_daily_digest_is_skipped_when_disabled(): void
    {
        $firestore = $this->firestore($this->baseSettings(['daily_digest_enabled' => false]), [
            ['id' => 'p1', 'name' => 'Widget', 'sku' => 'SKU-1', 'quantity' => 2, 'reorder_point' => 10],
        ]);

        $result = app(StockAutomationService::class)->dailyDigest($firestore, new InventorySettings());

        $this->assertSame('skipped', $result['status']);
        $this->assertSame([], $this->created);
    }

    public function test_auto_reorder_creates_orders_only_for_critical_items_without_open_orders(): void
    {
        $firestore = $this->firestore(
            $this->baseSettings(['auto_reorder_enabled' => true]),
            [
                ['id' => 'p1', 'name' => 'Widget', 'sku' => 'SKU-1', 'quantity' => 1, 'reorder_point' => 10, 'supplier_id' => 's1'],
                ['id' => 'p2', 'name' => 'Gadget', 'sku' => 'SKU-2', 'quantity' => 1, 'reorder_point' => 10, 'supplier_id' => 's1'],
                ['id' => 'p3', 'name' => 'Healthy', 'sku' => 'SKU-3', 'quantity' => 100, 'reorder_point' => 10, 'supplier_id' => 's1'],
            ],
            [],
            [['id' => 'po-1', 'product_id' => 'p2', 'status' => 'pending']],
            [['id' => 's1', 'name' => 'Acme']]
        );

        $result = app(StockAutomationService::class)->autoReorder($firestore, new InventorySettings());

        $this->assertSame(1, $result['created']);
        $orders = array_values(array_filter($this->created, fn (array $c): bool => $c[0] === 'purchase_orders'));
        $notifications = array_values(array_filter($this->created, fn (array $c): bool => $c[0] === 'notifications'));
        $this->assertCount(1, $orders);
        $this->assertSame('p1', $orders[0][1]['product_id']);
        $this->assertSame(19, $orders[0][1]['quantity']);
        $this->assertCount(1, $notifications);
        $this->assertSame('auto_reorder', $notifications[0][1]['type']);
    }

    public function test_stale_stock_alert_flags_products_not_moved_in_30_days(): void
    {
        $firestore = $this->firestore(
            $this->baseSettings(),
            [
                ['id' => 'p-old', 'name' => 'Old item', 'sku' => 'SKU-OLD', 'quantity' => 5, 'created_at' => now()->subDays(40)->toISOString()],
                ['id' => 'p-fresh', 'name' => 'Fresh item', 'sku' => 'SKU-NEW', 'quantity' => 5, 'created_at' => now()->subDays(40)->toISOString()],
            ],
            [
                ['id' => 'm1', 'product_id' => 'p-fresh', 'type' => 'in', 'quantity' => 5, 'created_at' => now()->toISOString()],
            ]
        );

        $result = app(StockAutomationService::class)->staleStock($firestore, new InventorySettings());

        $this->assertSame('sent', $result['status']);
        $this->assertSame(1, $result['stale']);
        $this->assertCount(1, $this->created);
        $this->assertSame('stale_stock', $this->created[0][1]['type']);
        $this->assertStringContainsString('Old item', $this->created[0][1]['body']);
    }

    public function test_artisan_automation_command_runs(): void
    {
        $firestore = $this->firestore($this->baseSettings(), [
            ['id' => 'p1', 'name' => 'Widget', 'sku' => 'SKU-1', 'quantity' => 2, 'reorder_point' => 10],
        ]);
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->assertSame(0, Artisan::call('inventory:run-automation daily-digest'));
        $this->assertCount(1, $this->created);
    }
}
