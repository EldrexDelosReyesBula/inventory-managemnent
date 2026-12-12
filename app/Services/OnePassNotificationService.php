<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class OnePassNotificationService
{
    /**
     * Send a low-stock alert to the signed-in OnePass user when notification delivery is configured.
     */
    public function sendLowStockAlert(array $product, string $onePassUserId): void
    {
        $quantity = (int) ($product['quantity'] ?? 0);
        $reorderPoint = (int) ($product['reorder_point'] ?? 0);

        $this->send(
            $product,
            $onePassUserId,
            'Low stock: '.($product['name'] ?? 'Inventory item'),
            "{$quantity} pcs remain (reorder at {$reorderPoint}).",
            'high'
        );
    }

    public function sendCriticalStockAlert(array $product, int $criticalThreshold, string $onePassUserId): void
    {
        $quantity = (int) ($product['quantity'] ?? 0);

        $this->send(
            $product,
            $onePassUserId,
            'Restock now: '.($product['name'] ?? 'Inventory item'),
            "Critical stock: {$quantity} pcs remain (restock at {$criticalThreshold} or below).",
            'urgent'
        );
    }

    public function sendApproachingStockAlert(array $product, int $reorderPoint, string $onePassUserId): void
    {
        $quantity = (int) ($product['quantity'] ?? 0);

        $this->send(
            $product,
            $onePassUserId,
            'Plan a reorder: '.($product['name'] ?? 'Inventory item'),
            "{$quantity} pcs remain; the low-stock threshold is {$reorderPoint}.",
            'low'
        );
    }

    public function sendStockMovementNotice(array $product, string $type, int $quantity, string $onePassUserId): void
    {
        $direction = $type === 'in' ? 'received' : 'dispatched';
        $this->send(
            $product,
            $onePassUserId,
            ucfirst($type === 'in' ? 'stock received' : 'stock dispatched').': '.($product['name'] ?? 'Inventory item'),
            "{$quantity} pcs {$direction}. Current stock: ".(int) ($product['quantity'] ?? 0).'.'
        );
    }

    private function send(array $product, string $onePassUserId, string $title, string $body, string $priority = 'normal'): void
    {
        $token = config('services.onepass.notifications.access_token');
        if (! config('services.onepass.notifications.enabled') || ! $token || $onePassUserId === '') {
            return;
        }

        $baseUrl = rtrim((string) config('services.onepass.base_url'), '/');

        // OnePass Notification API limits: title 255 chars, body 5,000 chars,
        // and action/render URLs must be HTTPS — omit them on plain-HTTP installs.
        $payload = [
            'target_audience' => 'user_id',
            'target_id' => $onePassUserId,
            'title' => Str::limit($title, 255, ''),
            'body' => Str::limit($body, 5000, ''),
            'category' => config('services.onepass.notifications.category', 'inventory') ?: 'inventory',
            'priority' => in_array($priority, ['low', 'normal', 'high', 'urgent'], true) ? $priority : 'normal',
            'source_app' => config('services.onepass.notifications.source_app', 'Stockroom'),
            'meta' => [
                'product_id' => (string) ($product['id'] ?? ''),
                'sku' => (string) ($product['sku'] ?? ''),
            ],
        ];

        $actionUrl = route('inventory.overview');
        if (! str_starts_with($actionUrl, 'https://')) {
            // Behind a proxy the request scheme can lag the public URL;
            // APP_URL is the canonical origin OnePass will deep-link to.
            $configuredAppUrl = rtrim((string) config('app.url', ''), '/');
            if (str_starts_with($configuredAppUrl, 'https://')) {
                $actionUrl = $configuredAppUrl.(parse_url($actionUrl, PHP_URL_PATH) ?: '/inventory');
            }
        }
        if (str_starts_with($actionUrl, 'https://')) {
            $payload['action_url'] = $actionUrl;
            $payload['action_label'] = 'View inventory';
        }

        try {
            Http::withToken($token)
                ->acceptJson()
                ->asJson()
                ->timeout(8)
                ->post($baseUrl.'/api/v1/notifications/send', $payload)->throw();
        } catch (\Throwable $exception) {
            // Inventory writes must not be rolled back or reported as failed because OnePass is unavailable.
            logger()->warning('OnePass inventory notification could not be delivered.', [
                'product_id' => $product['id'] ?? null,
                'status' => method_exists($exception, 'response') ? $exception->response?->status() : null,
            ]);
        }
    }
}
