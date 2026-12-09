<?php

namespace Tests\Feature;

use App\Services\FirestoreStore;
use Mockery;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.onepass.notifications.enabled' => false]);
    }

    public function test_custom_purchase_order_does_not_change_on_hand_stock(): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()->with('products', 'product-1')->andReturn([
            'id' => 'product-1',
            'name' => 'Campus Laptop',
            'sku' => 'LAPTOP-1',
            'quantity' => 3,
            'reorder_point' => 5,
            'supplier_id' => 'supplier-1',
        ]);
        $firestore->shouldReceive('find')->once()->with('suppliers', 'supplier-1')->andReturn([
            'id' => 'supplier-1',
            'name' => 'Campus Supply',
        ]);
        $firestore->shouldReceive('create')
            ->once()
            ->with('purchase_orders', Mockery::on(fn (array $order): bool => $order['quantity'] === 37
                && $order['status'] === 'pending'
                && $order['product_id'] === 'product-1'
                && $order['supplier_id'] === 'supplier-1'))
            ->andReturn(['id' => 'order-1']);
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('stock.reorder', 'product-1'), ['quantity' => 37, 'notes' => 'Urgent'])
            ->assertRedirect(route('purchase-orders.index'))
            ->assertSessionHas('success');
    }

    public function test_purchase_order_receipt_updates_stock_and_order_in_the_same_movement_write(): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()->with('settings', 'system')->andReturn(null);
        $firestore->shouldReceive('all')->once()->with('products')->andReturn([[
            'id' => 'product-1',
            'name' => 'Campus Laptop',
            'sku' => 'LAPTOP-1',
            'quantity' => 12,
            'reorder_point' => 5,
        ]]);
        $firestore->shouldReceive('find')->once()->with('purchase_orders', 'order-1')->andReturn([
            'id' => 'order-1',
            'product_id' => 'product-1',
            'quantity' => 10,
            'received_quantity' => 3,
        ]);
        $firestore->shouldReceive('recordMovement')
            ->once()
            ->with(
                Mockery::on(fn (array $product): bool => $product['quantity'] === 19),
                Mockery::on(fn (array $movement): bool => $movement['type'] === 'in'
                    && $movement['quantity'] === 7
                    && $movement['notes'] === 'Purchase order order-1'),
                Mockery::on(fn (array $update): bool => $update['id'] === 'order-1'
                    && $update['fields']['received_quantity'] === 10
                    && $update['fields']['status'] === 'received'),
                Mockery::on(fn (array $notification): bool => $notification['type'] === 'stock_in'
                    && $notification['read_at'] === null)
            );
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('stock.in'), [
                'sku' => 'LAPTOP-1',
                'quantity' => 7,
                'purchase_order_id' => 'order-1',
                'notes' => 'Purchase order order-1',
            ])
            ->assertRedirect(route('stock.index'))
            ->assertSessionHas('success');
    }

    public function test_purchase_order_receipt_cannot_exceed_remaining_quantity(): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()->with('settings', 'system')->andReturn(null);
        $firestore->shouldReceive('all')->once()->with('products')->andReturn([[
            'id' => 'product-1',
            'name' => 'Campus Laptop',
            'sku' => 'LAPTOP-1',
            'quantity' => 12,
            'reorder_point' => 5,
        ]]);
        $firestore->shouldReceive('find')->once()->with('purchase_orders', 'order-1')->andReturn([
            'id' => 'order-1',
            'product_id' => 'product-1',
            'quantity' => 10,
            'received_quantity' => 8,
        ]);
        $firestore->shouldNotReceive('recordMovement');
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('stock.in'), [
                'sku' => 'LAPTOP-1',
                'quantity' => 3,
                'purchase_order_id' => 'order-1',
            ])
            ->assertSessionHasErrors('quantity');
    }

    public function test_stock_out_persists_dispatch_recipient_reference_and_notes(): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()->with('settings', 'system')->andReturn(null);
        $firestore->shouldReceive('all')->once()->with('products')->andReturn([[
            'id' => 'product-1',
            'name' => 'Campus Laptop',
            'sku' => 'LAPTOP-1',
            'quantity' => 12,
            'reorder_point' => 5,
        ]]);
        $firestore->shouldReceive('recordMovement')
            ->once()
            ->with(
                Mockery::on(fn (array $product): bool => $product['quantity'] === 7),
                Mockery::on(fn (array $movement): bool => $movement['type'] === 'out'
                    && $movement['notes'] === 'Dispatch to: Media Office | Reference: DO-42 | Notes: Handle with care'
                    && $movement['dispatch_to'] === 'Media Office'
                    && $movement['reference'] === 'DO-42'),
                null,
                Mockery::on(fn (array $notification): bool => $notification['type'] === 'approaching_low_stock'
                    && $notification['read_at'] === null)
            );
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('stock.out'), [
                'sku' => 'LAPTOP-1',
                'quantity' => 5,
                'dispatch_to' => 'Media Office',
                'reference' => 'DO-42',
                'notes' => 'Handle with care',
            ])
            ->assertRedirect(route('stock.index'))
            ->assertSessionHas('success');
    }
}
