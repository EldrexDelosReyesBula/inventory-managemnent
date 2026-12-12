<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * Server-side proxy to the signed-in member's OnePass inbox
 * (GET /api/v1/notifications, PATCH .../read, GET .../unread-count)
 * using the session OAuth access token — never exposed to the browser.
 */
class OnePassInboxService
{
    /**
     * @return array{configured:bool, notifications:array<int, array<string, mixed>>, unread:int, error?:string}
     */
    public function list(?string $token, int $page = 1, int $perPage = 20, bool $unreadOnly = false): array
    {
        if (! $token) {
            return ['configured' => false, 'notifications' => [], 'unread' => 0];
        }

        $baseUrl = rtrim((string) config('services.onepass.base_url'), '/');
        $query = array_filter([
            'page' => $page,
            'per_page' => $perPage,
            'unread' => $unreadOnly ? '1' : null,
        ]);

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(10)
                ->get($baseUrl.'/api/v1/notifications', $query);

            if (! $response->successful()) {
                logger()->warning('OnePass inbox read was rejected.', ['status' => $response->status()]);

                return ['configured' => true, 'notifications' => [], 'unread' => 0, 'error' => 'onepass_unavailable'];
            }

            $json = $response->json();
            $items = $json['data'] ?? $json['notifications'] ?? (is_array($json) && array_is_list($json) ? $json : []);
            $notifications = collect(is_array($items) ? $items : [])
                ->map(fn (array $item): array => $this->normalize($item))
                ->values()
                ->all();

            $unread = $this->unreadCount($token, $baseUrl)
                ?? collect($notifications)->whereNull('read_at')->count();

            return ['configured' => true, 'notifications' => $notifications, 'unread' => $unread];
        } catch (\Throwable $e) {
            logger()->warning('OnePass inbox could not be loaded.', ['error' => $e->getMessage()]);

            return ['configured' => true, 'notifications' => [], 'unread' => 0, 'error' => 'onepass_unavailable'];
        }
    }

    /** @return array{status:string, reason?:string} */
    public function markRead(?string $token, string $notificationId): array
    {
        if (! $token || $notificationId === '') {
            return ['status' => 'skipped', 'reason' => 'not_configured'];
        }

        $baseUrl = rtrim((string) config('services.onepass.base_url'), '/');

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->asJson()
                ->timeout(8)
                ->patch($baseUrl.'/api/v1/notifications/'.rawurlencode($notificationId).'/read');

            return $response->successful()
                ? ['status' => 'sent']
                : ['status' => 'failed', 'reason' => 'http_'.$response->status()];
        } catch (\Throwable $e) {
            logger()->warning('OnePass notification could not be marked read.', ['error' => $e->getMessage()]);

            return ['status' => 'failed', 'reason' => 'request_failed'];
        }
    }

    private function unreadCount(string $token, string $baseUrl): ?int
    {
        try {
            $response = Http::withToken($token)->acceptJson()->timeout(5)
                ->get($baseUrl.'/api/v1/notifications/unread-count');
            if (! $response->successful()) {
                return null;
            }
            $value = $response->json('unread_count') ?? $response->json('unread') ?? $response->json('count');

            return is_numeric($value) ? (int) $value : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param array<string, mixed> $item @return array<string, mixed> */
    private function normalize(array $item): array
    {
        $readAt = $item['read_at'] ?? null;
        if ($readAt === null && (! empty($item['is_read']) || ! empty($item['read']))) {
            $readAt = $item['updated_at'] ?? now()->toISOString();
        }
        $priority = strtolower((string) ($item['priority'] ?? 'normal'));
        $category = (string) ($item['category'] ?? $item['source_app'] ?? 'OnePass');
        [$icon, $colour] = $this->iconFor($category, $priority, (string) ($item['title'] ?? ''));

        $actionUrl = (string) ($item['action_url'] ?? '');
        if (! str_starts_with($actionUrl, 'https://')) {
            $actionUrl = '';
        }

        return [
            'id' => (string) ($item['id'] ?? ''),
            'title' => (string) ($item['title'] ?? 'Notification'),
            'body' => (string) ($item['body'] ?? $item['message'] ?? ''),
            'category' => $category,
            'priority' => $priority,
            'icon' => $icon,
            'colour' => $colour,
            'read_at' => $readAt,
            'time' => (string) ($item['created_at'] ?? $item['sent_at'] ?? now()->toISOString()),
            'source_app' => (string) ($item['source_app'] ?? 'OnePass'),
            'action_url' => $actionUrl,
            'action_label' => (string) ($item['action_label'] ?? ''),
        ];
    }

    /** @return array{0:string, 1:string} [icon, colour] using bundled free FA glyphs only */
    private function iconFor(string $category, string $priority, string $title): array
    {
        $haystack = mb_strtolower($category.' '.$title);

        if ($priority === 'urgent' || str_contains($haystack, 'critical')) {
            return ['fa-triangle-exclamation', 'danger'];
        }
        if ($priority === 'high' || str_contains($haystack, 'low stock')) {
            return ['fa-circle-exclamation', 'warning'];
        }
        if (str_contains($haystack, 'stock in') || str_contains($haystack, 'received') || str_contains($haystack, 'delivery')) {
            return ['fa-arrow-down', 'success'];
        }
        if (str_contains($haystack, 'stock out') || str_contains($haystack, 'dispatched')) {
            return ['fa-arrow-up', 'info'];
        }
        if (str_contains($haystack, 'report')) {
            return ['fa-chart-column', 'info'];
        }
        // 'stockroom' kept for notifications sent before the ICS IMS rename.
        if (str_contains($haystack, 'inventory') || str_contains($haystack, 'ics ims') || str_contains($haystack, 'stockroom') || str_contains($haystack, 'stock')) {
            return ['fa-box-open', 'info'];
        }

        return ['fa-bell', 'info'];
    }
}
