<?php

namespace App\Http\Controllers;

use App\Services\OnePassAccessGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Inbound OnePass webhook receiver (HMAC-SHA256 signed).
 *
 * Events: app.revoked, user.deleted, user.status_changed, token.revoked.
 * Signature header: X-OnePass-Signature: t=<unix>,v1=<hex hmac of "{t}.{body}">
 * signed with ONEPASS_CLIENT_SECRET. Timestamps older than 5 minutes are
 * rejected to prevent replay.
 */
class OnePassWebhookController extends Controller
{
    public function handle(Request $request, OnePassAccessGuard $guard): JsonResponse
    {
        $secret = (string) (config('services.onepass.client_secret') ?? '');
        if ($secret === '') {
            return response()->json(['error' => 'webhook_not_configured'], 503);
        }

        $signatureHeader = (string) $request->header('X-OnePass-Signature', '');
        if (! preg_match('/t=(\d+),v1=([a-f0-9]+)/i', $signatureHeader, $matches)) {
            return response()->json(['error' => 'invalid_signature_format'], 400);
        }

        [, $timestamp, $receivedHash] = $matches;

        if (abs(time() - (int) $timestamp) > 300) {
            return response()->json(['error' => 'webhook_timestamp_expired'], 400);
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);
        if (! hash_equals(strtolower($expected), strtolower($receivedHash))) {
            return response()->json(['error' => 'signature_verification_failed'], 401);
        }

        $payload = json_decode($request->getContent(), true);
        if (! is_array($payload) || empty($payload['event'])) {
            return response()->json(['error' => 'invalid_payload'], 400);
        }

        $event = (string) $payload['event'];
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $identifiers = $this->identifiers($payload, $data);

        $revoke = in_array($event, ['app.revoked', 'user.deleted', 'token.revoked'], true);
        $clear = false;

        if ($event === 'user.status_changed') {
            $status = strtolower((string) ($data['status'] ?? $data['new_status'] ?? $payload['status'] ?? ''));
            if (in_array($status, ['suspended', 'deleted', 'disabled', 'inactive', 'revoked', 'banned'], true)) {
                $revoke = true;
            } elseif ($status === 'active') {
                $clear = true;
            }
        }

        if (($revoke || $clear) && $identifiers !== []) {
            try {
                $revoke ? $guard->revokeUser($identifiers) : $guard->clearUser($identifiers);
            } catch (\Throwable $e) {
                // Non-2xx makes OnePass retry with backoff.
                logger()->error('OnePass webhook revocation could not be recorded.', [
                    'event' => $event,
                    'error' => $e->getMessage(),
                ]);

                return response()->json(['error' => 'revocation_unavailable'], 500);
            }
        }

        return response()->json(['status' => 'received', 'event' => $event]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    private function identifiers(array $payload, array $data): array
    {
        $candidates = [];
        foreach ([$payload, $data] as $source) {
            foreach (['sub', 'user_id', 'id', 'student_id', 'member_number'] as $field) {
                if (isset($source[$field]) && (is_string($source[$field]) || is_int($source[$field]))) {
                    $candidates[] = (string) $source[$field];
                }
            }
        }

        return array_values(array_unique(array_filter($candidates, fn (string $id): bool => $id !== '')));
    }
}
