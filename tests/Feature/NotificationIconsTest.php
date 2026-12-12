<?php

namespace Tests\Feature;

use App\Http\Controllers\NotificationController;
use App\Services\FirestoreStore;
use App\Services\InventorySettings;
use Mockery;
use Tests\TestCase;

class NotificationIconsTest extends TestCase
{
    public function test_notification_icons_use_bundled_fontawesome_glyphs(): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->with('settings', 'system')->andReturn(['low_stock_threshold' => 10]);
        $firestore->shouldReceive('all')->with('products')->andReturn([]);
        $firestore->shouldReceive('all')->with('notifications')->andReturn([
            [
                'id' => 'n-old-icon',
                'type' => 'stock_in',
                // Previously stored icon that is NOT in the free FA bundle (rendered blank).
                'icon' => 'fa-arrow-down-to-line',
                'colour' => 'success',
                'title' => 'Stock In: Widget',
                'body' => '+5 pcs',
                'created_at' => '2026-12-11T09:00:00+08:00',
                'read_at' => null,
                'page' => 'stock',
            ],
            [
                'id' => 'n-digest',
                'type' => 'daily_digest',
                'title' => 'Daily stock digest',
                'body' => '1 critical',
                'created_at' => '2026-12-12T08:00:00+08:00',
                'read_at' => null,
                'page' => 'notifications',
            ],
        ]);
        $firestore->shouldReceive('all')->with('stock_movements')->andReturn([
            [
                'id' => 'm1',
                'product_id' => 'missing',
                'type' => 'out',
                'quantity' => 3,
                'notes' => 'Dispatch',
                'created_at' => '2026-12-12T10:00:00+08:00',
            ],
        ]);

        $response = app(NotificationController::class)->index($firestore, new InventorySettings());
        $notifications = collect($response->getData(true)['notifications']);

        $byId = $notifications->keyBy('id');
        $this->assertSame('fa-arrow-down', $byId['n-old-icon']['icon']);
        $this->assertSame('fa-calendar-day', $byId['n-digest']['icon']);
        $this->assertSame('warning', $byId['n-digest']['colour']);

        $legacy = $notifications->firstWhere('type', 'stock_out');
        $this->assertSame('fa-arrow-up', $legacy['icon']);

        // Every emitted icon must be present in the bundled FA CSS.
        $faCss = file_get_contents(public_path('vendor/fontawesome/css/all.min.css'));
        foreach ($notifications as $item) {
            $this->assertStringContainsString((string) $item['icon'], $faCss, $item['icon'].' missing from FA bundle');
        }
    }
}
