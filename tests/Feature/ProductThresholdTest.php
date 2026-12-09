<?php

namespace Tests\Feature;

use App\Services\FirestoreStore;
use Mockery;
use Tests\TestCase;

class ProductThresholdTest extends TestCase
{
    public function test_unchecked_custom_threshold_follows_workspace_default(): void
    {
        $this->updateProduct(['reorder_point_custom' => '0'], 15, false);
    }

    public function test_checked_custom_threshold_remains_product_specific(): void
    {
        $this->updateProduct([
            'reorder_point_custom' => '1',
            'reorder_point' => 7,
        ], 7, true);
    }

    public function test_new_product_uses_workspace_location_and_default_threshold(): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('all')->once()->with('products')->andReturn([]);
        $firestore->shouldReceive('find')->once()->with('settings', 'system')->andReturn([
            'low_stock_threshold' => 15,
            'default_location' => 'Receiving Dock',
        ]);
        $firestore->shouldReceive('create')
            ->once()
            ->with('products', Mockery::on(fn (array $data): bool => $data['location'] === 'Receiving Dock'
                && $data['reorder_point'] === 15
                && $data['reorder_point_custom'] === false))
            ->andReturn(['id' => 'product-1', 'name' => 'Campus Laptop', 'sku' => 'LAPTOP-1']);
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('products.store'), [
                'name' => 'Campus Laptop',
                'sku' => 'LAPTOP-1',
                'category' => 'Electronics',
                'quantity' => 10,
                'location' => '',
            ])
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('success');
    }

    private function updateProduct(array $thresholdInput, int $expectedPoint, bool $isCustom): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()->with('products', 'product-1')->andReturn([
            'id' => 'product-1',
            'name' => 'Campus Laptop',
            'sku' => 'LAPTOP-1',
            'supplier_id' => null,
        ]);
        $firestore->shouldReceive('all')->once()->with('products')->andReturn([[
            'id' => 'product-1',
            'sku' => 'LAPTOP-1',
        ]]);
        $firestore->shouldReceive('find')->once()->with('settings', 'system')->andReturn([
            'currency' => 'USD ($)',
            'low_stock_threshold' => 15,
        ]);
        $firestore->shouldReceive('update')
            ->once()
            ->with('products', 'product-1', Mockery::on(fn (array $data): bool => $data['reorder_point'] === $expectedPoint
                && $data['reorder_point_custom'] === $isCustom))
            ->andReturn(['id' => 'product-1', 'name' => 'Campus Laptop', 'sku' => 'LAPTOP-1']);
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->put(route('products.update', 'product-1'), [
                'name' => 'Campus Laptop',
                'sku' => 'LAPTOP-1',
                'category' => 'Electronics',
                'supplier_id' => '',
                'quantity' => 10,
                'price' => '100.00',
            ] + $thresholdInput)
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('success');
    }
}
