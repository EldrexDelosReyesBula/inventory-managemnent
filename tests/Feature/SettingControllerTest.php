<?php

namespace Tests\Feature;

use App\Services\FirestoreStore;
use Mockery;
use Tests\TestCase;

class SettingControllerTest extends TestCase
{
    public function test_inventory_settings_are_persisted_for_subsequent_requests(): void
    {
        $storedSettings = null;
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')
            ->twice()
            ->with('settings', 'system')
            ->andReturnUsing(function () use (&$storedSettings) {
                return $storedSettings;
            });
        $firestore->shouldReceive('create')
            ->once()
            ->withArgs(function (string $collection, array $data, string $id) use (&$storedSettings): bool {
                $storedSettings = ['id' => $id] + $data;

                return $collection === 'settings'
                    && $id === 'system'
                    && $data['currency'] === 'EUR (€)'
                    && $data['low_stock_threshold'] === 15
                    && $data['default_location'] === 'Receiving Dock';
            })
            ->andReturnUsing(fn (string $collection, array $data, string $id) => ['id' => $id] + $data);
        foreach (['suppliers', 'products', 'stock_movements', 'purchase_orders'] as $collection) {
            $firestore->shouldReceive('all')->once()->with($collection)->andReturn([]);
        }
        $this->app->instance(FirestoreStore::class, $firestore);

        $session = ['onepass_user' => ['sub' => 'member-1']];
        $this->withSession($session)->post(route('settings.update'), [
            'admin_name' => 'Jane Operations Lead',
            'admin_email' => 'jane.lead@warehouse.local',
            'currency' => 'EUR (€)',
            'low_stock_threshold' => 15,
            'default_location' => 'Receiving Dock',
        ])
            ->assertRedirect(route('settings.index'))
            ->assertSessionHas('success')
            ->assertSessionHas('admin_name', 'Jane Operations Lead')
            ->assertSessionMissing('inventory_currency')
            ->assertSessionMissing('inventory_low_stock_threshold');

        $this->withSession($session)->get(route('settings.index'))
            ->assertOk()
            ->assertSee('value="EUR (€)"', false)
            ->assertSee('value="15"', false)
            ->assertSee('value="Receiving Dock"', false);
    }
}
