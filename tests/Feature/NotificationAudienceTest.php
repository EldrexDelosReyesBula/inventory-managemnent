<?php

namespace Tests\Feature;

use App\Services\FirestoreStore;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class NotificationAudienceTest extends TestCase
{
    public function test_feed_hides_other_users_routine_notices_but_shows_broadcasts(): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->with('settings', 'system')->andReturn([
            'currency' => 'USD ($)', 'low_stock_threshold' => 10, 'default_location' => 'Main warehouse',
        ]);
        $firestore->shouldReceive('all')->with('products')->andReturn([]);
        $firestore->shouldReceive('all')->with('notifications')->andReturn([
            [
                'id' => 'n1', 'type' => 'stock_out', 'title' => 'Stock Out: OtherItem',
                'body' => '-1 pcs', 'user_id' => 'member-2', 'movement_id' => 'mv1',
                'created_at' => now()->subHour()->toISOString(), 'read_at' => null,
            ],
            [
                'id' => 'n2', 'type' => 'stock_in', 'title' => 'Stock In: Mine',
                'body' => '+5 pcs', 'user_id' => 'member-1', 'movement_id' => 'mv2',
                'created_at' => now()->subMinutes(30)->toISOString(), 'read_at' => null,
            ],
            [
                'id' => 'n3', 'type' => 'critical_stock', 'title' => 'Critical stock: Widget',
                'body' => '1 pcs left', 'user_id' => null,
                'created_at' => now()->subMinutes(10)->toISOString(), 'read_at' => null,
            ],
            [
                'id' => 'n4', 'type' => 'daily_digest', 'title' => 'Daily stock digest',
                'created_at' => now()->toISOString(), 'read_at' => null,
            ],
        ]);
        // Both movements already have stored notifications, so neither may
        // reappear as a synthesized legacy item in another user's feed.
        $firestore->shouldReceive('all')->with('stock_movements')->andReturn([
            ['id' => 'mv1', 'type' => 'out', 'quantity' => 1, 'product_id' => 'px', 'created_at' => now()->subHour()->toISOString()],
            ['id' => 'mv2', 'type' => 'in', 'quantity' => 5, 'product_id' => 'px', 'created_at' => now()->subMinutes(30)->toISOString()],
        ]);
        $this->app->instance(FirestoreStore::class, $firestore);

        $response = $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->getJson('/api/notifications')
            ->assertOk();

        $titles = collect($response->json('notifications'))->pluck('title');
        $this->assertTrue($titles->contains('Stock In: Mine'));
        $this->assertTrue($titles->contains('Critical stock: Widget'));
        $this->assertTrue($titles->contains('Daily stock digest'));
        $this->assertFalse($titles->contains('Stock Out: OtherItem'));
        // Unread counts only what this member may see (3), not member-2's routine notice.
        $this->assertSame(3, $response->json('unread'));
    }

    public function test_critical_crossing_pushes_to_all_known_members(): void
    {
        config([
            'services.onepass.base_url' => 'https://onepass.test',
            'services.onepass.notifications.enabled' => true,
            'services.onepass.notifications.access_token' => 'server-token',
        ]);
        Http::fake([
            'https://onepass.test/api/v1/notifications/send' => Http::response([], 201),
        ]);

        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()->with('settings', 'system')->andReturn([
            'low_stock_threshold' => 10,
        ]);
        $firestore->shouldReceive('all')->once()->with('products')->andReturn([[
            'id' => 'product-1', 'name' => 'Critical item', 'sku' => 'CRITICAL-1',
            'quantity' => 20, 'reorder_point' => 10, 'reorder_point_custom' => false,
        ]]);
        $firestore->shouldReceive('all')->once()->with('members')->andReturn([
            ['sub' => 'member-1'],
            ['sub' => 'member-2'],
        ]);
        $firestore->shouldReceive('recordMovement')->once()
            ->with(
                Mockery::any(),
                Mockery::type('array'),
                null,
                Mockery::on(fn (array $notification): bool => $notification['type'] === 'critical_stock'
                    && array_key_exists('user_id', $notification) && $notification['user_id'] === null)
            );
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('stock.out'), ['sku' => 'CRITICAL-1', 'quantity' => 15])
            ->assertRedirect(route('stock.index'));

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => ($request['target_id'] ?? null) === 'member-1');
        Http::assertSent(fn (Request $request): bool => ($request['target_id'] ?? null) === 'member-2');
    }

    public function test_routine_movement_pushes_only_to_actor_and_tags_notification(): void
    {
        config([
            'services.onepass.base_url' => 'https://onepass.test',
            'services.onepass.notifications.enabled' => true,
            'services.onepass.notifications.access_token' => 'server-token',
        ]);
        Http::fake([
            'https://onepass.test/api/v1/notifications/send' => Http::response([], 201),
        ]);

        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()->with('settings', 'system')->andReturn([
            'low_stock_threshold' => 10,
        ]);
        $firestore->shouldReceive('all')->once()->with('products')->andReturn([[
            'id' => 'product-1', 'name' => 'Routine item', 'sku' => 'ROUTINE-1',
            'quantity' => 100, 'reorder_point' => 10, 'reorder_point_custom' => false,
        ]]);
        $firestore->shouldReceive('all')->with('members')->never();
        $firestore->shouldReceive('recordMovement')->once()
            ->with(
                Mockery::any(),
                Mockery::type('array'),
                null,
                Mockery::on(fn (array $notification): bool => $notification['type'] === 'stock_in'
                    && ($notification['user_id'] ?? null) === 'member-1')
            );
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('stock.in'), ['sku' => 'ROUTINE-1', 'quantity' => 5])
            ->assertRedirect(route('stock.index'));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => ($request['target_id'] ?? null) === 'member-1');
    }

    public function test_sign_in_records_member_for_critical_broadcasts(): void
    {
        config([
            'services.onepass.base_url' => 'https://onepass.test',
            'services.onepass.client_id' => 'client-1',
            'services.onepass.client_secret' => 'secret-1',
            'services.onepass.redirect_uri' => 'https://onepass.test/auth/onepass/callback',
        ]);
        Http::fake([
            'https://onepass.test/oauth/token' => Http::response(['access_token' => 'tok-1'], 200),
            'https://onepass.test/oauth/userinfo' => Http::response([
                'sub' => 'member-99', 'name' => 'New Member', 'email' => 'new@ics.test',
            ], 200),
        ]);

        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->once()
            ->with('members', hash('sha256', 'member-99'))
            ->andReturn(null);
        $firestore->shouldReceive('create')->once()
            ->with('members', Mockery::on(fn (array $data): bool => $data['sub'] === 'member-99'
                && $data['name'] === 'New Member'
                && ! isset($data['email'])), hash('sha256', 'member-99'))
            ->andReturn(['id' => hash('sha256', 'member-99')]);
        $this->app->instance(FirestoreStore::class, $firestore);

        $this->withSession(['onepass_oauth' => ['verifier' => 'v', 'state' => 'state-1']])
            ->get('/auth/onepass/callback?state=state-1&code=code-1')
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('onepass_user.sub', 'member-99');
    }
}
