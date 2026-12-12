<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Services\FirestoreStore;
use App\Services\InventorySettings;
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

    public function store(StoreProductRequest $request, FirestoreStore $firestore, InventorySettings $settings): RedirectResponse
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
        $supplierId = $data['supplier_id'] ?? null;
        if (! empty($supplierId) && ! $firestore->find('suppliers', $supplierId)) {
            return back()->withInput()->withErrors(['supplier_id' => 'Choose a supplier from the list.']);
        }

        $data['supplier_id'] = $supplierId ?: null;
        $systemSettings = $settings->get($firestore);
        $managedCategory = $this->managedCategory($firestore, (string) ($data['category'] ?? ''));
        $data['reorder_point_custom'] = (bool) ($data['reorder_point_custom'] ?? false);
        $data['reorder_point'] = $data['reorder_point_custom']
            ? (int) ($data['reorder_point'] ?? $systemSettings['low_stock_threshold'])
            : $this->categoryReorderPoint($managedCategory) ?? $systemSettings['low_stock_threshold'];
        $data['location'] = trim((string) ($data['location'] ?? ''))
            ?: (($managedCategory['default_location'] ?? '') ?: $systemSettings['default_location']);
        $data['price'] = (float) ($data['price'] ?? 0);
        $data['created_at'] = now()->toISOString();
        $data['updated_at'] = $data['created_at'];
        $product = $firestore->create('products', $data);

        return redirect()->route('products.index')->with('success', "Product '{$product['name']}' ({$product['sku']}) added.");
    }

    public function show(string $product, FirestoreStore $firestore): JsonResponse
    {
        $productData = $firestore->find('products', $product);
        abort_unless($productData, 404);
        unset($productData['__firestore_update_time']);

        return response()->json($productData);
    }

    public function lookup(string $sku, FirestoreStore $firestore): JsonResponse
    {
        $product = collect($firestore->all('products'))->first(fn ($row) => strcasecmp($row['sku'] ?? '', $sku) === 0);
        if (! $product) {
            return response()->json(['found' => false, 'message' => "No product found with SKU '{$sku}'."], 404);
        }

        unset($product['__firestore_update_time']);
        $supplier = ! empty($product['supplier_id']) ? $firestore->find('suppliers', $product['supplier_id']) : null;
        if ($supplier) {
            unset($supplier['__firestore_update_time']);
        }
        $product['supplier'] = $supplier;
        return response()->json(['found' => true, 'product' => $product]);
    }

    public function update(UpdateProductRequest $request, string $product, FirestoreStore $firestore, InventorySettings $settings): RedirectResponse
    {
        $current = $firestore->find('products', $product);
        abort_unless($current, 404);
        $data = $request->validated();
        $duplicate = collect($firestore->all('products'))->contains(fn ($row) => $row['id'] !== $product && strcasecmp($row['sku'] ?? '', $data['sku']) === 0);
        if ($duplicate) {
            return back()->withInput()->withErrors(['sku' => 'That SKU is already in use.']);
        }
        $supplierId = $data['supplier_id'] ?? null;
        if (! empty($supplierId) && ! $firestore->find('suppliers', $supplierId)) {
            return back()->withInput()->withErrors(['supplier_id' => 'Choose a supplier from the list.']);
        }

        $data['supplier_id'] = $supplierId ?: null;
        $systemSettings = $settings->get($firestore);
        $managedCategory = $this->managedCategory($firestore, (string) ($data['category'] ?? ''));
        $data['reorder_point_custom'] = (bool) ($data['reorder_point_custom'] ?? false);
        $data['reorder_point'] = $data['reorder_point_custom']
            ? (int) ($data['reorder_point'] ?? $systemSettings['low_stock_threshold'])
            : $this->categoryReorderPoint($managedCategory) ?? $systemSettings['low_stock_threshold'];
        $data['location'] = trim((string) ($data['location'] ?? ''))
            ?: (($managedCategory['default_location'] ?? '') ?: $systemSettings['default_location']);
        $data['price'] = (float) ($data['price'] ?? 0);
        $data['updated_at'] = now()->toISOString();
        $updated = $firestore->update('products', $product, $data);

        return redirect()->route('products.index')->with('success', "Product '{$updated['name']}' ({$updated['sku']}) updated.");
    }

    /**
     * The managed category row for a product category name, if one exists.
     * Best-effort: category defaults are optional config, so a lookup failure
     * must never block saving a product.
     *
     * @return array<string, mixed>|null
     */
    private function managedCategory(FirestoreStore $firestore, string $name): ?array
    {
        if (trim($name) === '') {
            return null;
        }
        try {
            $match = collect($firestore->all('categories'))
                ->first(fn (array $row): bool => strcasecmp(trim((string) ($row['name'] ?? '')), trim($name)) === 0);
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }

        return $match;
    }

    /** @param array<string, mixed>|null $managedCategory */
    private function categoryReorderPoint(?array $managedCategory): ?int
    {
        return isset($managedCategory['reorder_point']) && $managedCategory['reorder_point'] !== null
            ? (int) $managedCategory['reorder_point']
            : null;
    }

    public function destroy(string $product, FirestoreStore $firestore): RedirectResponse
    {
        $current = $firestore->find('products', $product);
        abort_unless($current, 404);
        $firestore->delete('products', $product);

        return redirect()->route('products.index')->with('success', "Product '{$current['name']}' ({$current['sku']}) removed.");
    }
}
