<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Server-side revocation list fed by signed OnePass webhooks
 * (app.revoked / user.deleted / user.status_changed / token.revoked).
 * A successful OnePass sign-in clears the entry, so re-consent works.
 */
class OnePassAccessGuard
{
    /** @param array<int, string|null> $identifiers OnePass sub / user_id / student_id / member_number */
    public function revokeUser(array $identifiers): void
    {
        foreach ($this->normalize($identifiers) as $id) {
            Cache::forever($this->key($id), now()->toISOString());
        }
    }

    /** @param array<int, string|null> $identifiers */
    public function clearUser(array $identifiers): void
    {
        foreach ($this->normalize($identifiers) as $id) {
            Cache::forget($this->key($id));
        }
    }

    /** @param array<string, mixed> $onePassUser session['onepass_user'] payload */
    public function isRevoked(array $onePassUser): bool
    {
        $candidates = [
            $onePassUser['sub'] ?? null,
            $onePassUser['id'] ?? null,
            $onePassUser['user_id'] ?? null,
            $onePassUser['student_id'] ?? null,
            $onePassUser['member_number'] ?? null,
        ];

        foreach ($this->normalize($candidates) as $id) {
            if (Cache::has($this->key($id))) {
                return true;
            }
        }

        return false;
    }

    private function key(string $identifier): string
    {
        return 'onepass:revoked:'.sha1($identifier);
    }

    /**
     * @param  array<int, mixed>  $identifiers
     * @return array<int, string>
     */
    private function normalize(array $identifiers): array
    {
        $normalized = [];
        foreach ($identifiers as $identifier) {
            if (is_string($identifier) && trim($identifier) !== '') {
                $normalized[] = trim($identifier);
            } elseif (is_int($identifier)) {
                $normalized[] = (string) $identifier;
            }
        }

        return array_values(array_unique($normalized));
    }
}
