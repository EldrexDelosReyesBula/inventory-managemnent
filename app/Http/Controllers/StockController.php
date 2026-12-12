<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecordStockInRequest;
use App\Http\Requests\RecordStockOutRequest;
use App\Services\FirestoreStore;
use App\Services\InventorySettings;
use App\Services\OnePassNotificationService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

class StockController extends Controller
{
    public function index(Request $request, InventoryController $inventory): View
    {
        return $inventory->renderView($request, 'stock');
    }

    public function stockIn(RecordStockInRequest $request, FirestoreStore $firestore, InventorySettings $settings, OnePassNotificationService $onePassNotifications): RedirectResponse
    {
        return $this->adjustStock($request, $firestore, $settings, $onePassNotifications, 'in');
    }

    public function stockOut(RecordStockOutRequest $request, FirestoreStore $firestore, InventorySettings $settings, OnePassNotificationService $onePassNotifications): RedirectResponse
    {
        return $this->adjustStock($request, $firestore, $settings, $onePassNotifications, 'out');
    }

    public function reorder(Request $request, string $product, FirestoreStore $firestore): RedirectResponse
    {
        $item = $firestore->find('products', $product);
        abort_unless($item, 404);
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $supplier = ! empty($item['supplier_id']) ? $firestore->find('suppliers', (string) $item['supplier_id']) : null;
        if (! $supplier) {
            throw ValidationException::withMessages([
                'supplier_id' => 'Assign a supplier to this product before creating a purchase order.',
            ]);
        }
        $now = now()->toISOString();
        $order = $firestore->create('purchase_orders', [
            'product_id' => (string) $item['id'],
            'product_name' => (string) $item['name'],
            'sku' => (string) $item['sku'],
            'supplier_id' => (string) $supplier['id'],
            'supplier_name' => (string) $supplier['name'],
            'quantity' => (int) $validated['quantity'],
            'notes' => $validated['notes'] ?? '',
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return redirect()->route('purchase-orders.index')
            ->with('success', "Purchase order {$order['id']} created for {$validated['quantity']} × {$item['name']}. Stock will change when the delivery is received.");
    }

    private function adjustStock(RecordStockInRequest|RecordStockOutRequest $request, FirestoreStore $firestore, InventorySettings $settings, OnePassNotificationService $onePassNotifications, string $type): RedirectResponse
    {
        $validated = $request->validated();
        $item = collect($firestore->all('products'))->first(fn ($product) => strcasecmp($product['sku'] ?? '', $validated['sku']) === 0);
        if (! $item) {
            return back()->withInput()->with('error', 'No product matches that SKU.');
        }
        $previousQuantity = (int) $item['quantity'];
        $defaultThreshold = $settings->get($firestore)['low_stock_threshold'];
        $reorderPoint = $settings->reorderPoint($item, $defaultThreshold);
        $criticalThreshold = $settings->criticalThreshold($reorderPoint);
        $quantity = (int) $validated['quantity'];
        $purchaseOrderUpdate = null;
        if ($type === 'in' && ! empty($validated['purchase_order_id'])) {
            $purchaseOrder = $firestore->find('purchase_orders', $validated['purchase_order_id']);
            if (! $purchaseOrder || (string) ($purchaseOrder['product_id'] ?? '') !== (string) $item['id']) {
                throw ValidationException::withMessages([
                    'purchase_order_id' => 'The selected purchase order does not match this product.',
                ]);
            }
            $receivedQuantity = (int) ($purchaseOrder['received_quantity'] ?? 0) + $quantity;
            if ($receivedQuantity > (int) ($purchaseOrder['quantity'] ?? 0)) {
                throw ValidationException::withMessages([
                    'quantity' => 'The received quantity exceeds the remaining purchase-order quantity.',
                ]);
            }
            $purchaseOrderUpdate = [
                'id' => $purchaseOrder['id'],
                'expected_update_time' => $purchaseOrder['__firestore_update_time'] ?? null,
                'fields' => [
                    'received_quantity' => $receivedQuantity,
                    'status' => $receivedQuantity === (int) $purchaseOrder['quantity'] ? 'received' : 'partial',
                    'updated_at' => now()->toISOString(),
                ],
            ];
        }
        if ($type === 'out' && (int) $item['quantity'] < $quantity) {
            return back()->withInput()->with('error', "Insufficient stock for '{$item['name']}'. Available: {$item['quantity']}.");
        }

        $item['quantity'] = (int) $item['quantity'] + ($type === 'in' ? $quantity : -$quantity);
        $createdAt = now()->toISOString();
        $item['updated_at'] = $createdAt;
        $notes = $validated['notes'] ?? '';
        if ($type === 'out') {
            $details = array_filter([
                ! empty($validated['dispatch_to']) ? 'Dispatch to: '.$validated['dispatch_to'] : null,
                ! empty($validated['reference']) ? 'Reference: '.$validated['reference'] : null,
                $notes !== '' ? 'Notes: '.$notes : null,
            ]);
            $notes = implode(' | ', $details);
        }
        $movementNotes = $notes !== '' ? $notes : ($type === 'in' ? 'Stock In entry' : 'Stock Out entry');
        $crossedCriticalThreshold = $type === 'out'
            && $previousQuantity > $criticalThreshold
            && (int) $item['quantity'] <= $criticalThreshold;
        $crossedLowStockThreshold = $type === 'out'
            && $previousQuantity > $reorderPoint
            && (int) $item['quantity'] <= $reorderPoint;
        $crossedEarlyWarningThreshold = $type === 'out'
            && $previousQuantity > $reorderPoint * 2
            && (int) $item['quantity'] <= $reorderPoint * 2;
        if ($crossedCriticalThreshold) {
            $notification = [
                'type' => 'critical_stock',
                'title' => "Critical stock: {$item['name']}",
                'body' => "{$item['quantity']} pcs left (restock at {$criticalThreshold} or below)",
                'icon' => 'fa-triangle-exclamation',
                'colour' => 'danger',
                'page' => 'low-stock',
                'threshold' => $criticalThreshold,
            ];
        } elseif ($crossedLowStockThreshold) {
            $notification = [
                'type' => 'low_stock',
                'title' => "Low stock: {$item['name']}",
                'body' => "{$item['quantity']} pcs left (reorder at {$reorderPoint})",
                'icon' => 'fa-triangle-exclamation',
                'colour' => 'warning',
                'page' => 'low-stock',
                'threshold' => $reorderPoint,
            ];
        } elseif ($crossedEarlyWarningThreshold) {
            $notification = [
                'type' => 'approaching_low_stock',
                'title' => "Plan a reorder: {$item['name']}",
                'body' => "{$item['quantity']} pcs left; low-stock threshold is {$reorderPoint}",
                'icon' => 'fa-circle-exclamation',
                'colour' => 'warning',
                'page' => 'low-stock',
                'threshold' => $reorderPoint * 2,
            ];
        } else {
            $notification = [
                'type' => 'stock_'.$type,
                'title' => ($type === 'in' ? 'Stock In: ' : 'Stock Out: ').$item['name'],
                'body' => ($type === 'in' ? '+' : '−').$quantity.' pcs · '.$movementNotes,
                'icon' => $type === 'in' ? 'fa-arrow-down' : 'fa-arrow-up',
                'colour' => $type === 'in' ? 'success' : 'info',
                'page' => 'stock',
            ];
        }
        // Audience policy: threshold alerts (critical/low/approaching) are
        // broadcast to every app user (user_id null); routine movement
        // notices belong to the actor only (user_id = actor's OnePass sub).
        $onePassUserId = (string) $request->session()->get('onepass_user.sub', '');
        $isThresholdAlert = $crossedCriticalThreshold || $crossedLowStockThreshold || $crossedEarlyWarningThreshold;
        $notification += [
            'product_id' => (string) $item['id'],
            'sku' => (string) $item['sku'],
            'quantity' => (int) $item['quantity'],
            'user_id' => $isThresholdAlert ? null : $onePassUserId,
            'created_at' => $createdAt,
            'read_at' => null,
        ];
        try {
            $firestore->recordMovement($item, [
                'product_id' => $item['id'], 'type' => $type, 'quantity' => $quantity,
                'notes' => $movementNotes,
                'dispatch_to' => $validated['dispatch_to'] ?? null,
                'reference' => $validated['reference'] ?? null,
                'created_at' => $createdAt,
            ], $purchaseOrderUpdate, $notification);
        } catch (RequestException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The stock movement could not be saved. Please try again.');
        }

        $item['reorder_point'] = $reorderPoint;
        if ($crossedCriticalThreshold) {
            // Critical means the whole workspace must know: push to every
            // known member (directory recorded at sign-in), not just the
            // actor who triggered the crossing.
            foreach ($this->criticalAlertRecipients($firestore, $onePassUserId) as $recipientId) {
                $onePassNotifications->sendCriticalStockAlert($item, $criticalThreshold, $recipientId);
            }
        } elseif ($crossedLowStockThreshold) {
            $onePassNotifications->sendLowStockAlert($item, $onePassUserId);
        } elseif ($crossedEarlyWarningThreshold) {
            $onePassNotifications->sendApproachingStockAlert($item, $reorderPoint, $onePassUserId);
        } else {
            $onePassNotifications->sendStockMovementNotice($item, $type, $quantity, $onePassUserId);
        }

        $sign = $type === 'in' ? '+' : '−';
        return redirect()->route('stock.index')->with('success', "Stock {$type} recorded: {$sign}{$quantity} pcs for '{$item['name']}'.");
    }

    /**
     * Recipients for a critical-stock OnePush: every known member
     * (directory recorded at sign-in), with the actor always included
     * even if the directory lookup fails or misses them.
     *
     * @return array<int, string>
     */
    private function criticalAlertRecipients(FirestoreStore $firestore, string $actorId): array
    {
        try {
            $ids = collect($firestore->all('members'))
                ->pluck('sub')
                ->map(fn ($sub): string => (string) $sub)
                ->filter()
                ->unique()
                ->values()
                ->all();
        } catch (\Throwable $exception) {
            report($exception);
            $ids = [];
        }

        if ($actorId !== '' && ! in_array($actorId, $ids, true)) {
            $ids[] = $actorId;
        }

        return $ids;
    }
}
