<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecordStockInRequest;
use App\Http\Requests\RecordStockOutRequest;
use App\Services\FirestoreStore;
use App\Services\OnePassNotificationService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockController extends Controller
{
    public function index(Request $request, InventoryController $inventory): View
    {
        return $inventory->renderView($request, 'stock');
    }

    public function stockIn(RecordStockInRequest $request, FirestoreStore $firestore, OnePassNotificationService $onePassNotifications): RedirectResponse
    {
        return $this->adjustStock($request, $firestore, $onePassNotifications, 'in');
    }

    public function stockOut(RecordStockOutRequest $request, FirestoreStore $firestore, OnePassNotificationService $onePassNotifications): RedirectResponse
    {
        return $this->adjustStock($request, $firestore, $onePassNotifications, 'out');
    }

    public function reorder(string $product, FirestoreStore $firestore): RedirectResponse
    {
        $item = $firestore->find('products', $product);
        abort_unless($item, 404);
        $quantity = max((int) ($item['reorder_point'] ?? 0) * 2, 20);
        $supplier = ! empty($item['supplier_id']) ? $firestore->find('suppliers', (string) $item['supplier_id']) : null;
        $supplierName = $supplier['name'] ?? 'General Warehouse Supplier';
        $item['quantity'] = (int) $item['quantity'] + $quantity;
        $item['updated_at'] = now()->toISOString();
        try {
            $firestore->recordMovement($item, [
                'product_id' => $item['id'], 'type' => 'in', 'quantity' => $quantity,
                'notes' => "Reordered from supplier: {$supplierName}", 'created_at' => now()->toISOString(),
            ]);
        } catch (RequestException $exception) {
            report($exception);

            return back()->with('error', 'The reorder could not be recorded. Please try again.');
        }

        return back()->with('success', "Reordered +{$quantity} pcs for '{$item['name']}' from {$supplierName}.");
    }

    private function adjustStock(RecordStockInRequest|RecordStockOutRequest $request, FirestoreStore $firestore, OnePassNotificationService $onePassNotifications, string $type): RedirectResponse
    {
        $validated = $request->validated();
        $item = collect($firestore->all('products'))->first(fn ($product) => strcasecmp($product['sku'] ?? '', $validated['sku']) === 0);
        if (! $item) {
            return back()->withInput()->with('error', 'No product matches that SKU.');
        }
        $previousQuantity = (int) $item['quantity'];
        $reorderPoint = (int) ($item['reorder_point'] ?? 0);
        $quantity = (int) $validated['quantity'];
        if ($type === 'out' && (int) $item['quantity'] < $quantity) {
            return back()->withInput()->with('error', "Insufficient stock for '{$item['name']}'. Available: {$item['quantity']}.");
        }

        $item['quantity'] = (int) $item['quantity'] + ($type === 'in' ? $quantity : -$quantity);
        $item['updated_at'] = now()->toISOString();
        try {
            $firestore->recordMovement($item, [
                'product_id' => $item['id'], 'type' => $type, 'quantity' => $quantity,
                'notes' => $validated['notes'] ?? ($type === 'in' ? 'Stock In entry' : 'Stock Out entry'),
                'created_at' => now()->toISOString(),
            ]);
        } catch (RequestException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The stock movement could not be saved. Please try again.');
        }

        if ($type === 'out' && $previousQuantity > $reorderPoint && (int) $item['quantity'] <= $reorderPoint) {
            $onePassNotifications->sendLowStockAlert($item, (string) $request->session()->get('onepass_user.sub', ''));
        }

        $sign = $type === 'in' ? '+' : '−';
        return redirect()->route('stock.index')->with('success', "Stock {$type} recorded: {$sign}{$quantity} pcs for '{$item['name']}'.");
    }
}
