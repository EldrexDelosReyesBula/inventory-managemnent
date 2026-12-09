<?php

namespace Tests\Feature;

use App\Http\Controllers\NotificationController;
use App\Services\FirestoreStore;
use App\Services\InventorySettings;
use Mockery;
use Tests\TestCase;

class NotificationPersistenceTest extends TestCase
{
    public function test_persisted_notifications_replace_duplicate_live_alerts_and_movement_entries(): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()->with('settings', 'system')->andReturn([
            'low_stock_threshold' => 10,
        ]);
        $firestore->shouldReceive('all')->once()->with('products')->andReturn([[
            'id' => 'product-1',
            'name' => 'Campus Laptop',
            'quantity' => 8,
            'reorder_point' => 10,
            'reorder_point_custom' => false,
        ]]);
        $firestore->shouldReceive('all')->once()->with('notifications')->andReturn([
            [
                'id' => 'alert-1',
                'type' => 'low_stock',
                'title' => 'Low stock: Campus Laptop',
                'body' => '8 pcs left',
                'icon' => 'fa-triangle-exclamation',
                'colour' => 'warning',
                'page' => 'low-stock',
                'product_id' => 'product-1',
                'quantity' => 8,
                'threshold' => 10,
                'created_at' => '2026-12-09T10:00:00Z',
                'read_at' => '2026-12-09T10:05:00Z',
            ],
            [
                'id' => 'movement-notification-1',
                'movement_id' => 'movement-1',
                'type' => 'stock_out',
                'title' => 'Stock Out: Campus Laptop',
                'body' => '−2 pcs · Dispatch to: Media Office',
                'icon' => 'unknown-icon',
                'colour' => 'unknown-colour',
                'page' => 'unsupported-page',
                'created_at' => '2026-12-09T10:10:00Z',
                'read_at' => null,
            ],
        ]);
        $firestore->shouldReceive('all')->once()->with('stock_movements')->andReturn([
            ['id' => 'movement-1', 'product_id' => 'product-1', 'type' => 'out', 'quantity' => 2],
            ['id' => 'legacy-1', 'product_id' => 'product-1', 'type' => 'in', 'quantity' => 1],
        ]);

        $response = app(NotificationController::class)->index($firestore, new InventorySettings());
        $data = $response->getData(true);
        $notifications = collect($data['notifications']);

        $this->assertSame(1, $data['unread']);
        $this->assertCount(3, $notifications);
        $this->assertSame(1, $notifications->where('id', 'alert-1')->count());
        $this->assertSame(1, $notifications->where('id', 'movement-notification-1')->count());
        $this->assertSame(1, $notifications->where('title', 'Stock Out: Campus Laptop')->count());
        $storedMovement = $notifications->firstWhere('id', 'movement-notification-1');
        $this->assertSame('fa-bell', $storedMovement['icon']);
        $this->assertSame('info', $storedMovement['colour']);
        $this->assertSame('stock', $storedMovement['page']);
    }

    public function test_authenticated_user_can_mark_a_stored_notification_as_read(): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()->with('notifications', 'notification-1')->andReturn([
            'id' => 'notification-1',
            'read_at' => null,
        ]);
        $firestore->shouldReceive('update')
            ->once()
            ->with('notifications', 'notification-1', Mockery::on(
                fn (array $fields): bool => isset($fields['read_at']) && is_string($fields['read_at'])
            ))
            ->andReturn(['id' => 'notification-1']);
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->postJson(route('notifications.read', 'notification-1'))
            ->assertOk()
            ->assertJson(['id' => 'notification-1', 'read' => true]);
    }

    public function test_notification_read_endpoint_requires_onepass_authentication(): void
    {
        $this->postJson(route('notifications.read', 'notification-1'))
            ->assertRedirect(route('login'));
    }
}
