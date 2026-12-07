<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Services\FirestoreStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request, InventoryController $inventory): View
    {
        return $inventory->renderView($request, 'products');
    }

    public function create(Request $request, InventoryController $inventory): View
    {
        return $inventory->renderView($request, 'add-product');
    }

    public function store(StoreProductRequest $request, FirestoreStore $firestore): RedirectResponse
    {
        $data = $request->validated();
        $products = collect($firestore->all('products'));
        $sku = trim((string) ($data['sku'] ?? ''));
        if ($sku === '') {
            do {
                $sku = 'SKU-'.Str::upper(Str::random(8));
            } while ($products->contains(fn ($p) => strcasecmp($p['sku'] ?? '', $sku) === 0));
            $data['sku'] = $sku;
        }
        if ($products->contains(fn ($p) => strcasecmp($p['sku'] ?? '', $data['sku']) === 0)) {
            return back()->withInput()->withErrors(['sku' => 'That SKU is already in use.']);
        }
        if (! empty($data['supplier_id']) && ! $firestore->find('suppliers', $data['supplier_id'])) {
            return back()->withInput()->withErrors(['supplier_id' => 'Choose a supplier from the list.']);
        }

        $data['supplier_id'] = $data['supplier_id'] ?: null;
        $data['reorder_point'] = $data['reorder_point'] ?? (int) session('inventory_low_stock_threshold', 10);
        $data['price'] = (float) ($data['price'] ?? 0);
        $data['created_at'] = now()->toISOString();
        $data['updated_at'] = $data['created_at'];
        $product = $firestore->create('products', $data);

        return redirect()->route('products.index')->with('success', "Product '{$product['name']}' ({$product['sku']}) added.");
    }

    public function show(string $product, FirestoreStore $firestore): JsonResponse
    {
        return response()->json($firestore->find('products', $product) ?? abort(404));
    }

    public function lookup(string $sku, FirestoreStore $firestore): JsonResponse
    {
        $product = collect($firestore->all('products'))->first(fn ($row) => strcasecmp($row['sku'] ?? '', $sku) === 0);
        if (! $product) {
            return response()->json(['found' => false, 'message' => "No product found with SKU '{$sku}'."], 404);
        }

        $product['supplier'] = ! empty($product['supplier_id']) ? $firestore->find('suppliers', $product['supplier_id']) : null;
        return response()->json(['found' => true, 'product' => $product]);
    }

    public function update(UpdateProductRequest $request, string $product, FirestoreStore $firestore): RedirectResponse
    {
        $current = $firestore->find('products', $product);
        abort_unless($current, 404);
        $data = $request->validated();
        $duplicate = collect($firestore->all('products'))->contains(fn ($row) => $row['id'] !== $product && strcasecmp($row['sku'] ?? '', $data['sku']) === 0);
        if ($duplicate) {
            return back()->withInput()->withErrors(['sku' => 'That SKU is already in use.']);
        }
        if (! empty($data['supplier_id']) && ! $firestore->find('suppliers', $data['supplier_id'])) {
            return back()->withInput()->withErrors(['supplier_id' => 'Choose a supplier from the list.']);
        }

        $data['supplier_id'] = $data['supplier_id'] ?: null;
        $data['reorder_point'] = $data['reorder_point'] ?? (int) session('inventory_low_stock_threshold', 10);
        $data['price'] = (float) ($data['price'] ?? 0);
        $data['updated_at'] = now()->toISOString();
        $updated = $firestore->update('products', $product, $data);

        return redirect()->route('products.index')->with('success', "Product '{$updated['name']}' ({$updated['sku']}) updated.");
    }

    public function destroy(string $product, FirestoreStore $firestore): RedirectResponse
    {
        $current = $firestore->find('products', $product);
        abort_unless($current, 404);
        $firestore->delete('products', $product);

        return redirect()->route('products.index')->with('success', "Product '{$current['name']}' ({$current['sku']}) removed.");
    }
}
