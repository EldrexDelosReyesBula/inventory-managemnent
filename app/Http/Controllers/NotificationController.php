<?php

namespace App\Http\Controllers;

use App\Services\FirestoreStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class NotificationController extends Controller
{
    public function index(FirestoreStore $firestore): JsonResponse
    {
        $products = collect($firestore->all('products'))->keyBy('id');
        $lowStock = $products->filter(fn ($product) => (int) ($product['quantity'] ?? 0) <= (int) ($product['reorder_point'] ?? 0))
            ->sortBy('quantity')->take(8)->map(fn ($product) => [
                'type' => 'low_stock', 'icon' => 'fa-triangle-exclamation', 'colour' => 'warning',
                'title' => "Low stock: {$product['name']}",
                'body' => "{$product['quantity']} pcs left (reorder at {$product['reorder_point']})",
                'time' => now()->toISOString(), 'page' => 'low-stock',
            ]);

        $movements = collect($firestore->all('stock_movements'))->sortByDesc('created_at')->take(6)->map(function ($movement) use ($products) {
            $product = $products->get($movement['product_id'] ?? '') ?? ['name' => 'Inventory item'];
            $inbound = ($movement['type'] ?? '') === 'in';
            return [
                'type' => $inbound ? 'stock_in' : 'stock_out',
                'icon' => $inbound ? 'fa-arrow-down-to-line' : 'fa-arrow-up-from-line',
                'colour' => $inbound ? 'success' : 'info',
                'title' => ($inbound ? 'Stock In: ' : 'Stock Out: ').$product['name'],
                'body' => ($inbound ? '+' : '−').($movement['quantity'] ?? 0).' pcs · '.($movement['notes'] ?? ''),
                'time' => $movement['created_at'] ?? now()->toISOString(), 'page' => 'stock',
            ];
        });

        $all = $lowStock->concat($movements)->sortByDesc(fn ($item) => Carbon::parse($item['time'])->timestamp)->values();

        return response()->json(['count' => $all->count(), 'unread' => $lowStock->count(), 'notifications' => $all]);
    }
}
