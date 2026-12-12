<?php

namespace Tests\Feature;

use App\Services\FirestoreStore;
use Mockery;
use Tests\TestCase;

class DashboardAnalyticsViewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->with('settings', 'system')->andReturn([
            'currency' => 'USD ($)',
            'low_stock_threshold' => 10,
            'default_location' => 'Main warehouse',
        ]);
        $firestore->shouldReceive('all')->with('suppliers')->andReturn([
            ['id' => 's1', 'name' => 'Acme', 'email' => 'sales@acme.test', 'phone' => '123', 'supplied_items' => 'Widgets'],
        ]);
        $firestore->shouldReceive('all')->with('products')->andReturn([
            ['id' => 'p1', 'name' => 'Widget', 'sku' => 'SKU-1', 'category' => 'Hardware', 'quantity' => 5, 'reorder_point' => 10, 'price' => 12.5, 'location' => 'A1', 'supplier_id' => 's1', 'created_at' => now()->toISOString()],
            ['id' => 'p2', 'name' => 'Gadget', 'sku' => 'SKU-2', 'category' => 'Hardware', 'quantity' => 50, 'reorder_point' => 10, 'price' => 20, 'location' => 'A2', 'supplier_id' => 's1', 'created_at' => now()->toISOString()],
        ]);
        $firestore->shouldReceive('all')->with('stock_movements')->andReturn([
            ['id' => 'm1', 'product_id' => 'p1', 'type' => 'in', 'quantity' => 10, 'created_at' => now()->toISOString()],
            ['id' => 'm2', 'product_id' => 'p2', 'type' => 'out', 'quantity' => 3, 'created_at' => now()->subHour()->toISOString()],
        ]);
        $firestore->shouldReceive('all')->with('purchase_orders')->andReturn([]);
        $this->app->instance(FirestoreStore::class, $firestore);
    }

    public function test_dashboard_renders_admin_analytics_and_activity(): void
    {
        $this->withSession(['onepass_user' => ['sub' => 'member-1', 'name' => 'Admin']])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Stock activity')
            ->assertSee('Recent activity')
            ->assertSee('Widget')
            // Privacy boundary: no OnePass inbox tab/proxy — the app pushes
            // alerts to OnePass but never reads a member's inbox back.
            ->assertDontSee('id="onepassNotifList"', false)
            ->assertSee('never reads your OnePass inbox')
            ->assertSee('Search by name or SKU')
            ->assertSee('movements today')
            // phpunit pins MAIL_MAILER=array, so the supplier email composer
            // must show its not-configured notice instead of a live Send.
            ->assertSee('Email delivery is not configured on this deployment yet')
            // 7-day activity is a diverging (in above / out below) log chart
            // whose tooltips carry exact In/Out/Net values.
            ->assertSee('is-diverging', false)
            ->assertSee('Net +7 pcs', false);
    }

    public function test_onepass_inbox_proxy_endpoints_are_gone(): void
    {
        // The app may push to OnePass (notification.send) but must never
        // read a member's inbox back — the proxy routes are removed.
        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->getJson('/api/onepass/notifications')
            ->assertNotFound();

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->postJson('/api/onepass/notifications/op-1/read')
            ->assertNotFound();
    }

    public function test_settings_renders_automation_toggles(): void
    {
        $this->withSession(['onepass_user' => ['sub' => 'member-1', 'name' => 'Admin']])
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Daily low-stock digest')
            ->assertSee('Auto-create purchase orders')
            ->assertSee('Stale-stock alerts');
    }

    public function test_reports_renders_kpi_strip(): void
    {
        $this->withSession(['onepass_user' => ['sub' => 'member-1', 'name' => 'Admin']])
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Stock Health')
            ->assertSee('50%')
            ->assertSee('Daily')
            ->assertSee('Weekly')
            ->assertSee('Yearly')
            ->assertSee('data-analytics-period="monthly"', false)
            ->assertSee('"daily"', false)
            // Entry script must be cache-busted, otherwise browsers can keep
            // serving a stale script.js without the analytics period switcher.
            ->assertSee('js/script.js?v=', false)
            // Stock Movement is a line chart with a Linear/Log scale toggle.
            ->assertSee('data-analytics-scale="linear"', false)
            ->assertSee('data-analytics-scale="log"', false);
    }
}
