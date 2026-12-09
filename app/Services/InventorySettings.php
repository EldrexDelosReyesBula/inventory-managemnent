<?php

namespace App\Services;

class InventorySettings
{
    public function get(FirestoreStore $firestore): array
    {
        $stored = $firestore->find('settings', 'system') ?? [];

        return [
            'currency' => $stored['currency'] ?? 'USD ($)',
            'low_stock_threshold' => (int) ($stored['low_stock_threshold'] ?? 10),
            'default_location' => $stored['default_location'] ?? 'Main warehouse',
        ];
    }

    public function save(FirestoreStore $firestore, array $settings): void
    {
        $settings['updated_at'] = now()->toISOString();
        if ($firestore->find('settings', 'system')) {
            $firestore->update('settings', 'system', $settings);

            return;
        }

        $firestore->create('settings', $settings, 'system');
    }

    public function reorderPoint(array $product, int $defaultThreshold): int
    {
        $isCustom = array_key_exists('reorder_point_custom', $product)
            ? (bool) $product['reorder_point_custom']
            : (int) ($product['reorder_point'] ?? 10) !== 10;

        return $isCustom ? (int) ($product['reorder_point'] ?? $defaultThreshold) : $defaultThreshold;
    }

    public function criticalThreshold(int $reorderPoint): int
    {
        return max(1, intdiv($reorderPoint, 2));
    }
}
