<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class OnePassNotificationService
{
    /**
     * Send a low-stock alert to the signed-in OnePass user when notification delivery is configured.
     */
    public function sendLowStockAlert(array $product, string $onePassUserId): void
    {
        $token = config('services.onepass.notifications.access_token');
        if (! config('services.onepass.notifications.enabled') || ! $token || $onePassUserId === '') {
            return;
        }

        $quantity = (int) ($product['quantity'] ?? 0);
        $reorderPoint = (int) ($product['reorder_point'] ?? 0);
        $baseUrl = rtrim((string) config('services.onepass.base_url'), '/');

        try {
            Http::withToken($token)
                ->acceptJson()
                ->asJson()
                ->timeout(8)
                ->post($baseUrl.'/api/v1/notifications/send', [
                    'target_audience' => 'user_id',
                    'target_id' => $onePassUserId,
                    'title' => 'Low stock: '.($product['name'] ?? 'Inventory item'),
                    'body' => "{$quantity} pcs remain (reorder at {$reorderPoint}).",
                    'category' => 'inventory',
                    'action_url' => route('inventory.overview'),
                    'action_label' => 'View inventory',
                    'source_app' => config('services.onepass.notifications.source_app', 'Stockroom'),
                    'meta' => [
                        'product_id' => (string) ($product['id'] ?? ''),
                        'sku' => (string) ($product['sku'] ?? ''),
                    ],
                ])->throw();
        } catch (\Throwable $exception) {
            // Inventory writes must not be rolled back or reported as failed because OnePass is unavailable.
            logger()->warning('OnePass low-stock notification could not be delivered.', [
                'product_id' => $product['id'] ?? null,
                'status' => method_exists($exception, 'response') ? $exception->response?->status() : null,
            ]);
        }
    }
}
