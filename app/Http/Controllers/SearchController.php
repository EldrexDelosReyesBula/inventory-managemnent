<?php

namespace App\Http\Controllers;

use App\Services\FirestoreStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * System-wide live search across products, suppliers, and purchase orders.
 * Used by the topbar global search and the stock-in/out SKU fields.
 */
class SearchController extends Controller
{
    public function index(Request $request, FirestoreStore $firestore): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        $type = (string) $request->query('type', 'all');

        $empty = [
            'query' => $query,
            'products' => [],
            'suppliers' => [],
            'purchase_orders' => [],
        ];
        if ($query === '') {
            return response()->json($empty);
        }

        $needle = mb_strtolower($query);
        $contains = fn (mixed $value): bool => $value !== null && str_contains(mb_strtolower((string) $value), $needle);

        $products = [];
        if ($type === 'all' || $type === 'products') {
            $products = collect($firestore->all('products'))
                ->filter(fn (array $p): bool => $contains($p['name'] ?? null) || $contains($p['sku'] ?? null) || $contains($p['category'] ?? null))
                ->sortBy(fn (array $p): string => mb_strtolower((string) ($p['name'] ?? '')))
                ->take(8)
                ->map(fn (array $p): array => [
                    'id' => (string) ($p['id'] ?? ''),
                    'sku' => (string) ($p['sku'] ?? ''),
                    'name' => (string) ($p['name'] ?? ''),
                    'category' => (string) ($p['category'] ?? ''),
                    'quantity' => (int) ($p['quantity'] ?? 0),
                    'page' => 'products',
                ])
                ->values()
                ->all();
        }

        $suppliers = [];
        if ($type === 'all' || $type === 'suppliers') {
            $suppliers = collect($firestore->all('suppliers'))
                ->filter(fn (array $s): bool => $contains($s['name'] ?? null) || $contains($s['email'] ?? null) || $contains($s['supplied_items'] ?? null))
                ->sortBy(fn (array $s): string => mb_strtolower((string) ($s['name'] ?? '')))
                ->take(5)
                ->map(fn (array $s): array => [
                    'id' => (string) ($s['id'] ?? ''),
                    'name' => (string) ($s['name'] ?? ''),
                    'email' => (string) ($s['email'] ?? ''),
                    'page' => 'suppliers',
                ])
                ->values()
                ->all();
        }

        $orders = [];
        if ($type === 'all' || $type === 'orders') {
            $orders = collect($firestore->all('purchase_orders'))
                ->filter(fn (array $o): bool => $contains($o['id'] ?? null) || $contains($o['product_name'] ?? null) || $contains($o['sku'] ?? null) || $contains($o['supplier_name'] ?? null))
                ->sortByDesc('created_at')
                ->take(5)
                ->map(fn (array $o): array => [
                    'id' => (string) ($o['id'] ?? ''),
                    'product_name' => (string) ($o['product_name'] ?? ''),
                    'sku' => (string) ($o['sku'] ?? ''),
                    'supplier_name' => (string) ($o['supplier_name'] ?? ''),
                    'status' => (string) ($o['status'] ?? 'pending'),
                    'page' => 'purchase-orders',
                ])
                ->values()
                ->all();
        }

        return response()->json([
            'query' => $query,
            'products' => $products,
            'suppliers' => $suppliers,
            'purchase_orders' => $orders,
        ]);
    }
}
