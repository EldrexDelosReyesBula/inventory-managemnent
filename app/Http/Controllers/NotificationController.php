<?php

namespace App\Http\Controllers;

use App\Services\FirestoreStore;
use App\Services\InventorySettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class NotificationController extends Controller
{
    public function index(FirestoreStore $firestore, InventorySettings $settings): JsonResponse
    {
        $defaultThreshold = $settings->get($firestore)['low_stock_threshold'];
        $products = collect($firestore->all('products'))->keyBy('id');
        $stored = collect($firestore->all('notifications'));
        $storedMovementIds = $stored->pluck('movement_id')->filter()->flip();
        $storedAlertKeys = $stored
            ->sortByDesc(fn (array $item) => $item['created_at'] ?? '')
            ->filter(fn (array $item): bool => in_array($item['type'] ?? '', [
                'approaching_low_stock',
                'low_stock',
                'critical_stock',
            ], true))
            ->unique(fn (array $item): string => ($item['product_id'] ?? '').'|'.($item['type'] ?? ''))
            ->mapWithKeys(fn (array $item): array => [
                ($item['product_id'] ?? '').'|'.($item['type'] ?? '') => [
                    'quantity' => (int) ($item['quantity'] ?? -1),
                    'threshold' => (int) ($item['threshold'] ?? -1),
                ],
            ]);

        $stockAlerts = $products->map(function ($product) use ($settings, $defaultThreshold) {
            $reorderPoint = $settings->reorderPoint($product, $defaultThreshold);
            $criticalThreshold = $settings->criticalThreshold($reorderPoint);
            $quantity = (int) ($product['quantity'] ?? 0);

            if ($quantity <= $criticalThreshold) {
                return [
                    'type' => 'critical_stock', 'icon' => 'fa-triangle-exclamation', 'colour' => 'danger',
                    'title' => "Critical stock: {$product['name']}",
                    'body' => "{$quantity} pcs left (restock at {$criticalThreshold} or below)",
                    'priority' => 0, 'time' => now()->toISOString(), 'page' => 'low-stock',
                    'product_id' => (string) $product['id'], 'quantity' => $quantity,
                    'threshold' => $criticalThreshold, 'read_at' => null,
                ];
            }

            if ($quantity <= $reorderPoint) {
                return [
                    'type' => 'low_stock', 'icon' => 'fa-triangle-exclamation', 'colour' => 'warning',
                    'title' => "Low stock: {$product['name']}",
                    'body' => "{$quantity} pcs left (reorder at {$reorderPoint})",
                    'priority' => 1, 'time' => now()->toISOString(), 'page' => 'low-stock',
                    'product_id' => (string) $product['id'], 'quantity' => $quantity,
                    'threshold' => $reorderPoint, 'read_at' => null,
                ];
            }

            if ($quantity <= $reorderPoint * 2) {
                return [
                    'type' => 'approaching_low_stock', 'icon' => 'fa-circle-exclamation', 'colour' => 'warning',
                    'title' => "Plan a reorder: {$product['name']}",
                    'body' => "{$quantity} pcs left; low-stock threshold is {$reorderPoint}",
                    'priority' => 2, 'time' => now()->toISOString(), 'page' => 'low-stock',
                    'product_id' => (string) $product['id'], 'quantity' => $quantity,
                    'threshold' => $reorderPoint * 2, 'read_at' => null,
                ];
            }

            return null;
        })->filter(function (?array $alert) use ($storedAlertKeys): bool {
            if ($alert === null) {
                return false;
            }

            $storedAlert = $storedAlertKeys->get($alert['product_id'].'|'.$alert['type']);
            return $storedAlert === null
                || $storedAlert['quantity'] !== $alert['quantity']
                || $storedAlert['threshold'] !== $alert['threshold'];
        })->sortBy('priority')->take(8)->values();

        $allowedIcons = [
            'fa-triangle-exclamation',
            'fa-circle-exclamation',
            'fa-arrow-down-to-line',
            'fa-arrow-up-from-line',
            'fa-bell',
        ];
        $allowedColours = ['danger', 'warning', 'success', 'info'];
        $allowedPages = ['low-stock', 'stock', 'products', 'suppliers', 'purchase-orders', 'reports', 'settings'];
        $storedNotifications = $stored
            ->sortByDesc(fn (array $item) => $item['created_at'] ?? '')
            ->map(fn (array $item): array => [
                'id' => $item['id'],
                'type' => $item['type'] ?? 'inventory',
                'icon' => in_array($item['icon'] ?? '', $allowedIcons, true) ? $item['icon'] : 'fa-bell',
                'colour' => in_array($item['colour'] ?? '', $allowedColours, true) ? $item['colour'] : 'info',
                'title' => $item['title'] ?? 'Inventory update',
                'body' => $item['body'] ?? '',
                'time' => $item['created_at'] ?? now()->toISOString(),
                'page' => in_array($item['page'] ?? '', $allowedPages, true) ? $item['page'] : 'stock',
                'product_id' => $item['product_id'] ?? null,
                'read_at' => $item['read_at'] ?? null,
            ]);

        $legacyMovements = collect($firestore->all('stock_movements'))
            ->reject(fn (array $movement): bool => $storedMovementIds->has($movement['id'] ?? ''))
            ->sortByDesc('created_at')
            ->take(6)
            ->map(function ($movement) use ($products): array {
                $product = $products->get($movement['product_id'] ?? '') ?? ['name' => 'Inventory item'];
                $inbound = ($movement['type'] ?? '') === 'in';

                return [
                    'type' => $inbound ? 'stock_in' : 'stock_out',
                    'icon' => $inbound ? 'fa-arrow-down-to-line' : 'fa-arrow-up-from-line',
                    'colour' => $inbound ? 'success' : 'info',
                    'title' => ($inbound ? 'Stock In: ' : 'Stock Out: ').$product['name'],
                    'body' => ($inbound ? '+' : '−').($movement['quantity'] ?? 0).' pcs · '.($movement['notes'] ?? ''),
                    'time' => $movement['created_at'] ?? now()->toISOString(),
                    'page' => 'stock',
                    'read_at' => null,
                ];
            });

        $all = $stockAlerts
            ->concat($storedNotifications)
            ->concat($legacyMovements)
            ->sortByDesc(fn ($item) => Carbon::parse($item['time'])->timestamp)
            ->take(20)
            ->values()
            ->map(fn (array $item) => collect($item)->except('priority')->all());

        $unread = $stored->filter(fn (array $item): bool => empty($item['read_at']))->count()
            + $stockAlerts->count();

        return response()->json(['count' => $all->count(), 'unread' => $unread, 'notifications' => $all]);
    }

    public function markRead(string $notification, FirestoreStore $firestore): JsonResponse
    {
        $item = $firestore->find('notifications', $notification);
        abort_unless($item, 404);

        if (empty($item['read_at'])) {
            $firestore->update('notifications', $notification, ['read_at' => now()->toISOString()]);
        }

        return response()->json(['id' => $notification, 'read' => true]);
    }
}
