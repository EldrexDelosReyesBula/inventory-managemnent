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
        // Audience policy: stored notifications carrying a user_id are
        // routine movement notices for that actor only; notifications
        // without one (threshold alerts, automations, legacy rows) are
        // broadcast to every signed-in member.
        try {
            $currentUserId = (string) request()->session()->get('onepass_user.sub', '');
        } catch (\Throwable) {
            // No session bound (direct controller calls in tests): treat as
            // an anonymous member — broadcasts only, no actor-targeted items.
            $currentUserId = '';
        }
        $allStored = collect($firestore->all('notifications'));
        // Dedupe legacy movements against ALL stored notifications (even
        // another user's routine notice), or it would leak back into this
        // user's feed as a synthesized legacy item.
        $storedMovementIds = $allStored->pluck('movement_id')->filter()->flip();
        $stored = $allStored->filter(function (array $item) use ($currentUserId): bool {
            $userId = (string) ($item['user_id'] ?? '');

            return $userId === '' || $userId === $currentUserId;
        });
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

        // Only icons bundled in the free FontAwesome CSS may be used —
        // fa-arrow-down-to-line / fa-arrow-up-from-line are NOT in it (blank glyphs).
        $allowedIcons = [
            'fa-triangle-exclamation',
            'fa-circle-exclamation',
            'fa-arrow-down',
            'fa-arrow-up',
            'fa-download',
            'fa-upload',
            'fa-calendar-day',
            'fa-clipboard-list',
            'fa-box-open',
            'fa-clock',
            'fa-robot',
            'fa-bell',
        ];
        $allowedColours = ['danger', 'warning', 'success', 'info'];
        $allowedPages = ['low-stock', 'stock', 'products', 'suppliers', 'purchase-orders', 'reports', 'settings', 'notifications', 'dashboard'];
        $storedNotifications = $stored
            ->sortByDesc(fn (array $item) => $item['created_at'] ?? '')
            ->map(function (array $item) use ($allowedIcons, $allowedColours, $allowedPages): array {
                // Older stored notifications may carry glyphs that are absent
                // from the bundled FA CSS (they rendered as blank circles).
                // Map only those known-broken values by type; anything else
                // unknown keeps the generic bell fallback.
                $brokenIcons = ['fa-arrow-down-to-line', 'fa-arrow-up-from-line', ''];
                $storedIcon = (string) ($item['icon'] ?? '');
                $iconWasBroken = in_array($storedIcon, $brokenIcons, true);
                $type = (string) ($item['type'] ?? '');

                return [
                    'id' => $item['id'],
                    'type' => $item['type'] ?? 'inventory',
                    'icon' => in_array($storedIcon, $allowedIcons, true)
                        ? $storedIcon
                        : ($iconWasBroken ? $this->iconForType($type) : 'fa-bell'),
                    'colour' => in_array($item['colour'] ?? '', $allowedColours, true)
                        ? $item['colour']
                        : ($iconWasBroken ? $this->colourForType($type) : 'info'),
                    'title' => $item['title'] ?? 'Inventory update',
                    'body' => $item['body'] ?? '',
                    'time' => $item['created_at'] ?? now()->toISOString(),
                    'page' => in_array($item['page'] ?? '', $allowedPages, true) ? $item['page'] : 'stock',
                    'product_id' => $item['product_id'] ?? null,
                    'read_at' => $item['read_at'] ?? null,
                ];
            });

        $legacyMovements = collect($firestore->all('stock_movements'))
            ->reject(fn (array $movement): bool => $storedMovementIds->has($movement['id'] ?? ''))
            ->sortByDesc('created_at')
            ->take(6)
            ->map(function ($movement) use ($products): array {
                $product = $products->get($movement['product_id'] ?? '') ?? ['name' => 'Inventory item'];
                $inbound = ($movement['type'] ?? '') === 'in';

                return [
                    'type' => $inbound ? 'stock_in' : 'stock_out',
                    'icon' => $inbound ? 'fa-arrow-down' : 'fa-arrow-up',
                    'colour' => $inbound ? 'success' : 'info',
                    'title' => ($inbound ? 'Stock In: ' : 'Stock Out: ').$product['name'],
                    'body' => ($inbound ? '+' : '−').($movement['quantity'] ?? 0).' pcs · '.($movement['notes'] ?? ''),
                    'time' => $movement['created_at'] ?? now()->toISOString(),
                    'page' => 'stock',
                    'read_at' => null,
                ];
            });

        $limit = min(100, max(1, (int) request()->query('limit', 20)));

        $all = $stockAlerts
            ->concat($storedNotifications)
            ->concat($legacyMovements)
            ->sortByDesc(fn ($item) => Carbon::parse($item['time'])->timestamp)
            ->take($limit)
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

    private function iconForType(string $type): string
    {
        return match ($type) {
            'critical_stock' => 'fa-triangle-exclamation',
            'low_stock' => 'fa-triangle-exclamation',
            'approaching_low_stock' => 'fa-clock',
            'stock_in' => 'fa-arrow-down',
            'stock_out' => 'fa-arrow-up',
            'daily_digest' => 'fa-calendar-day',
            'auto_reorder' => 'fa-clipboard-list',
            'stale_stock' => 'fa-box-open',
            default => 'fa-bell',
        };
    }

    private function colourForType(string $type): string
    {
        return match ($type) {
            'critical_stock' => 'danger',
            'low_stock', 'approaching_low_stock', 'daily_digest', 'stale_stock' => 'warning',
            'stock_in' => 'success',
            default => 'info',
        };
    }
}
