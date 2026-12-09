<?php

namespace Tests\Feature;

use App\Services\FirestoreStore;
use Mockery;
use Tests\TestCase;

class SupplierDetailsTest extends TestCase
{
    public function test_store_address_and_owner_contact_are_saved_with_supplier(): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('all')->once()->with('suppliers')->andReturn([]);
        $firestore->shouldReceive('create')
            ->once()
            ->withArgs(function (string $collection, array $data): bool {
                return $collection === 'suppliers'
                    && $data['store_address'] === '12 Warehouse Road'
                    && $data['owner_name'] === 'Sam Owner'
                    && $data['owner_email'] === 'sam@example.test'
                    && $data['owner_phone'] === '+1 555 0100';
            })
            ->andReturn(['id' => 'supplier-1', 'name' => 'North Supply']);
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('suppliers.store'), [
                'name' => 'North Supply',
                'email' => 'north@example.test',
                'phone' => '+1 555 0111',
                'supplied_items' => 'Packing materials',
                'store_address' => '12 Warehouse Road',
                'owner_name' => 'Sam Owner',
                'owner_email' => 'sam@example.test',
                'owner_phone' => '+1 555 0100',
            ])
            ->assertRedirect(route('suppliers.index'))
            ->assertSessionHas('success', "Supplier 'North Supply' added.");
    }
}
