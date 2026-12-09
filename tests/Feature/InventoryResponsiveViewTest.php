<?php

namespace Tests\Feature;

use App\Services\FirestoreStore;
use Mockery;
use Tests\TestCase;

class InventoryResponsiveViewTest extends TestCase
{
    public function test_dashboard_and_stock_forms_render_mobile_and_full_page_workflows(): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()->with('settings', 'system')->andReturn([
            'currency' => 'USD ($)',
            'low_stock_threshold' => 10,
            'default_location' => 'Main warehouse',
        ]);
        $firestore->shouldReceive('all')->once()->with('suppliers')->andReturn([]);
        $firestore->shouldReceive('all')->once()->with('products')->andReturn([[
            'id' => 'product-1',
            'name' => 'Campus Laptop',
            'sku' => 'LAPTOP-1',
            'category' => 'Electronics',
            'quantity' => 21,
            'reorder_point' => 10,
            'reorder_point_custom' => false,
            'price' => '100.00',
            'location' => 'Aisle 2',
        ]]);
        $firestore->shouldReceive('all')->once()->with('stock_movements')->andReturn([]);
        $firestore->shouldReceive('all')->once()->with('purchase_orders')->andReturn([]);
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('images/ics-logo.svg')
            ->assertSee('mobile-card-table dashboard-recent-table', false)
            ->assertSee('Approaching Reorder')
            ->assertSee('stockInPageSku')
            ->assertSee('stockOutSku')
            ->assertSee('data-camera-target="stockOutBarcodeScan"', false)
            ->assertSee('cameraScannerDialog')
            ->assertSee('hardware-scanner-', false);
    }
}
