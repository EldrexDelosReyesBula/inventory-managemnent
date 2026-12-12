<?php

namespace Tests\Feature;

use App\Services\FirestoreStore;
use Mockery;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
{
    private function firestore(): Mockery\MockInterface
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->with('settings', 'system')->andReturn([
            'currency' => 'USD ($)',
            'low_stock_threshold' => 10,
            'default_location' => 'Main warehouse',
        ]);
        $this->app->instance(FirestoreStore::class, $firestore);

        return $firestore;
    }

    private function product(string $id, string $name, string $category): array
    {
        return [
            'id' => $id, 'name' => $name, 'sku' => 'SKU-'.$id, 'category' => $category,
            'quantity' => 5, 'reorder_point' => 10, 'price' => 12.5,
            'location' => 'A1', 'supplier_id' => null, 'created_at' => now()->toISOString(),
        ];
    }

    public function test_management_page_lists_categories_and_add_form(): void
    {
        $firestore = $this->firestore();
        $firestore->shouldReceive('all')->with('suppliers')->andReturn([]);
        $firestore->shouldReceive('all')->with('products')->andReturn([
            $this->product('p1', 'Drill', 'Power Tools'),
            $this->product('p2', 'Mouse', 'Accessories'),
        ]);
        $firestore->shouldReceive('all')->with('stock_movements')->andReturn([]);
        $firestore->shouldReceive('all')->with('purchase_orders')->andReturn([]);
        $firestore->shouldReceive('all')->with('categories')->andReturn([
            ['id' => 'cat-1', 'name' => 'Power Tools', 'default_location' => 'Tool Crib', 'reorder_point' => 3],
            ['id' => 'cat-2', 'name' => 'Cables', 'default_location' => null, 'reorder_point' => null],
        ]);

        $this->withSession(['onepass_user' => ['sub' => 'member-1', 'name' => 'Admin']])
            ->get(route('categories.index'))
            ->assertOk()
            ->assertSee('Add category')
            ->assertSee('Power Tools')
            ->assertSee('Tool Crib')
            ->assertSee('Cables')
            // Product-only category is shown until it is managed.
            ->assertSee('Accessories')
            ->assertSee('Not managed yet');
    }

    public function test_store_creates_category_with_defaults(): void
    {
        $firestore = $this->firestore();
        $firestore->shouldReceive('all')->once()->with('categories')->andReturn([]);
        $firestore->shouldReceive('create')->once()
            ->with('categories', Mockery::on(fn (array $data): bool => $data['name'] === 'Cables'
                && $data['default_location'] === 'Bin C'
                && $data['reorder_point'] === 4))
            ->andReturn(['id' => 'cat-1', 'name' => 'Cables']);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('categories.store'), [
                'name' => 'Cables',
                'default_location' => 'Bin C',
                'reorder_point' => '4',
            ])
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('success', "Category 'Cables' added.");
    }

    public function test_store_rejects_duplicate_name_case_insensitive(): void
    {
        $firestore = $this->firestore();
        $firestore->shouldReceive('all')->with('categories')->andReturn([
            ['id' => 'cat-1', 'name' => 'Cables', 'default_location' => null, 'reorder_point' => null],
        ]);
        $firestore->shouldReceive('create')->never();

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('categories.store'), ['name' => 'cables'])
            ->assertSessionHasErrors('name');
    }

    public function test_update_renames_category_and_cascades_to_products(): void
    {
        $firestore = $this->firestore();
        $firestore->shouldReceive('find')->with('categories', 'cat-1')->andReturn([
            'id' => 'cat-1', 'name' => 'Old Name', 'default_location' => null, 'reorder_point' => null,
        ]);
        $firestore->shouldReceive('all')->with('categories')->andReturn([
            ['id' => 'cat-1', 'name' => 'Old Name', 'default_location' => null, 'reorder_point' => null],
        ]);
        $firestore->shouldReceive('all')->with('products')->andReturn([
            $this->product('p1', 'Widget', 'Old Name'),
            $this->product('p2', 'Gadget', 'Other'),
        ]);
        $firestore->shouldReceive('update')->once()
            ->with('products', 'p1', Mockery::on(fn (array $data): bool => $data['category'] === 'New Name'))
            ->andReturn(['id' => 'p1']);
        $firestore->shouldReceive('update')->once()
            ->with('categories', 'cat-1', Mockery::on(fn (array $data): bool => $data['name'] === 'New Name'))
            ->andReturn(['id' => 'cat-1', 'name' => 'New Name']);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->put(route('categories.update', 'cat-1'), ['name' => 'New Name'])
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('success', "Category 'New Name' updated.");
    }

    public function test_delete_is_refused_while_products_use_the_category(): void
    {
        $firestore = $this->firestore();
        $firestore->shouldReceive('find')->with('categories', 'cat-1')->andReturn([
            'id' => 'cat-1', 'name' => 'Power Tools', 'default_location' => null, 'reorder_point' => null,
        ]);
        $firestore->shouldReceive('all')->with('products')->andReturn([
            $this->product('p1', 'Drill', 'power tools'),
        ]);
        $firestore->shouldReceive('delete')->never();

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->delete(route('categories.destroy', 'cat-1'))
            ->assertSessionHasErrors('category');
    }

    public function test_delete_removes_unused_category(): void
    {
        $firestore = $this->firestore();
        $firestore->shouldReceive('find')->with('categories', 'cat-1')->andReturn([
            'id' => 'cat-1', 'name' => 'Unused', 'default_location' => null, 'reorder_point' => null,
        ]);
        $firestore->shouldReceive('all')->with('products')->andReturn([
            $this->product('p1', 'Drill', 'Power Tools'),
        ]);
        $firestore->shouldReceive('delete')->once()->with('categories', 'cat-1');

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->delete(route('categories.destroy', 'cat-1'))
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('success', "Category 'Unused' removed.");
    }
}
