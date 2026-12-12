<?php

namespace Tests\Feature;

use App\Services\OnePassAccessGuard;
use Tests\TestCase;

class OnePassWebhookTest extends TestCase
{
    private string $secret = 'webhook-test-secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.onepass.client_secret' => $this->secret]);
    }

    private function signedPost(array $payload, ?int $timestamp = null, ?string $secret = null): \Illuminate\Testing\TestResponse
    {
        $timestamp ??= time();
        $body = json_encode($payload);
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret ?? $this->secret);

        return $this->call(
            'POST',
            '/webhooks/onepass',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_ONEPASS_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ],
            $body
        );
    }

    public function test_app_revoked_webhook_revokes_the_users_session(): void
    {
        $this->signedPost([
            'event' => 'app.revoked',
            'client_id' => 'client-1',
            'data' => ['user_id' => 'member-1', 'revoked_at' => '2026-12-12T00:00:00Z'],
        ])->assertOk()->assertJson(['status' => 'received']);

        $this->assertTrue(app(OnePassAccessGuard::class)->isRevoked(['sub' => 'member-1']));

        $this->withSession(['onepass_user' => ['sub' => 'member-1', 'name' => 'Member']])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_user_status_changed_to_suspended_revokes_and_active_clears(): void
    {
        $this->signedPost([
            'event' => 'user.status_changed',
            'data' => ['student_id' => 'member-2', 'status' => 'suspended'],
        ])->assertOk();

        $this->assertTrue(app(OnePassAccessGuard::class)->isRevoked(['sub' => 'member-2']));

        $this->signedPost([
            'event' => 'user.status_changed',
            'data' => ['student_id' => 'member-2', 'status' => 'active'],
        ])->assertOk();

        $this->assertFalse(app(OnePassAccessGuard::class)->isRevoked(['sub' => 'member-2']));
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $this->signedPost([
            'event' => 'app.revoked',
            'data' => ['user_id' => 'member-1'],
        ], secret: 'wrong-secret')
            ->assertStatus(401);

        $this->assertFalse(app(OnePassAccessGuard::class)->isRevoked(['sub' => 'member-1']));
    }

    public function test_expired_timestamp_is_rejected(): void
    {
        $this->signedPost([
            'event' => 'app.revoked',
            'data' => ['user_id' => 'member-1'],
        ], timestamp: time() - 600)
            ->assertStatus(400);
    }
}
