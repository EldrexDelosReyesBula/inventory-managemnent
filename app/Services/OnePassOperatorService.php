<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Tool Operator detection against OnePass (GET /api/v1/operator-access).
 *
 * Uses the signed-in user's OAuth access token (held server-side in the
 * session). Results are cached for seconds only — never for the session —
 * so a revocation/expiry lands fast. This is detection only: the tool
 * must still enforce the returned permissions before sensitive actions.
 */
class OnePassOperatorService
{
    /**
     * @return array<int, string> effective permission keys for the resource
     */
    public function permissionsFor(
        ?string $accessToken,
        ?string $userId,
        ?string $resourceType = null,
        ?string $resourceId = null
    ): array {
        if (! $accessToken || ! $userId) {
            return [];
        }

        $ttl = max(5, (int) config('services.onepass.operator.cache_seconds', 30));
        $key = 'onepass:operator:'.sha1($userId.'|'.($resourceType ?? '').'|'.($resourceId ?? ''));

        $permissions = Cache::remember($key, $ttl, function () use ($accessToken, $resourceType, $resourceId): array {
            $baseUrl = rtrim((string) config('services.onepass.base_url'), '/');
            $query = array_filter([
                'resource_type' => $resourceType,
                'resource_id' => $resourceId,
            ]);

            try {
                $response = Http::withToken($accessToken)
                    ->acceptJson()
                    ->timeout(5)
                    ->get($baseUrl.'/api/v1/operator-access', $query);

                if (! $response->successful()) {
                    return [];
                }

                $permissions = $response->json('permissions');

                return is_array($permissions)
                    ? array_values(array_filter(array_map(fn ($p): string => (string) $p, $permissions)))
                    : [];
            } catch (\Throwable $e) {
                logger()->debug('OnePass operator-access check failed.', ['error' => $e->getMessage()]);

                return [];
            }
        });

        return is_array($permissions) ? $permissions : [];
    }

    public function hasPermission(array $permissions, string $permission): bool
    {
        return in_array($permission, $permissions, true);
    }
}
