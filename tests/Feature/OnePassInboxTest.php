<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OnePassInboxTest extends TestCase
{
    public function test_inbox_proxy_returns_normalized_onepass_notifications(): void
    {
        config(['services.onepass.base_url' => 'https://onepass.test']);
        Http::fake([
            'https://onepass.test/api/v1/notifications/unread-count' => Http::response(['unread_count' => 1], 200),
            'https://onepass.test/api/v1/notifications*' => Http::response([
                'data' => [
                    [
                        'id' => 'op-1',
                        'title' => 'Stock In: Widget',
                        'body' => '+20 pcs received',
                        'category' => 'inventory',
                        'priority' => 'normal',
                        'source_app' => 'Stockroom',
                        'read_at' => null,
                        'created_at' => '2026-12-12T09:00:00+08:00',
                        'action_url' => 'https://inventory.example.test/inventory',
                        'action_label' => 'View inventory',
                    ],
                ],
            ], 200),
        ]);

        $this->withSession([
            'onepass_user' => ['sub' => 'member-1'],
            'onepass_access_token' => 'user-token-123',
        ])
            ->getJson('/api/onepass/notifications')
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('notifications.0.id', 'op-1')
            ->assertJsonPath('notifications.0.icon', 'fa-arrow-down')
            ->assertJsonPath('notifications.0.action_url', 'https://inventory.example.test/inventory');

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/api/v1/notifications')
            && $request->header('Authorization')[0] === 'Bearer user-token-123');
    }

    public function test_inbox_without_session_token_reports_not_configured(): void
    {
        Http::fake();

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->getJson('/api/onepass/notifications')
            ->assertOk()
            ->assertJsonPath('configured', false)
            ->assertJsonPath('notifications', []);

        Http::assertNothingSent();
    }

    public function test_mark_read_proxies_to_onepass(): void
    {
        config(['services.onepass.base_url' => 'https://onepass.test']);
        Http::fake([
            'https://onepass.test/api/v1/notifications/op-1/read' => Http::response([], 200),
        ]);

        $this->withSession([
            'onepass_user' => ['sub' => 'member-1'],
            'onepass_access_token' => 'user-token-123',
        ])
            ->postJson('/api/onepass/notifications/op-1/read')
            ->assertOk()
            ->assertJsonPath('status', 'sent');

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/api/v1/notifications/op-1/read')
            && $request->method() === 'PATCH');
    }
}
