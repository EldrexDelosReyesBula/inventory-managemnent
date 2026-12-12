<?php

namespace App\Http\Controllers;

use App\Services\FirestoreStore;
use App\Services\InventorySettings;
use App\Services\XlsxWriter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Spreadsheet (.xlsx) export of the product catalogue.
 * Accepts an optional sku list (the rows currently visible in the UI);
 * without one, the whole catalogue is exported.
 */
class ExportController extends Controller
{
    public function products(Request $request, FirestoreStore $firestore, InventorySettings $settings, XlsxWriter $xlsx): Response
    {
        $skus = $this->requestedSkus($request);
        $threshold = $settings->get($firestore)['low_stock_threshold'];
        $suppliers = collect($firestore->all('suppliers'))->keyBy('id');

        $products = collect($firestore->all('products'))
            ->when($skus !== [], fn ($rows) => $rows->filter(
                fn (array $p): bool => in_array(mb_strtolower((string) ($p['sku'] ?? '')), $skus, true)
            ))
            ->sortBy(fn (array $p): string => mb_strtolower((string) ($p['name'] ?? '')))
            ->values();

        $rows = [['SKU', 'Product', 'Category', 'Unit Price', 'Quantity', 'Reorder Point', 'Status', 'Supplier', 'Location']];
        $statusCounts = ['In stock' => 0, 'Approaching reorder' => 0, 'Low stock' => 0, 'Critical stock' => 0, 'Out of stock' => 0];
        $categoryCounts = [];
        $totalUnits = 0;

        foreach ($products as $product) {
            $reorderPoint = $settings->reorderPoint($product, $threshold);
            $critical = $settings->criticalThreshold($reorderPoint);
            $quantity = (int) ($product['quantity'] ?? 0);
            $status = match (true) {
                $quantity <= 0 => 'Out of stock',
                $quantity <= $critical => 'Critical stock',
                $quantity <= $reorderPoint => 'Low stock',
                $quantity <= $reorderPoint * 2 => 'Approaching reorder',
                default => 'In stock',
            };
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
            $category = (string) ($product['category'] ?: 'Uncategorized');
            $categoryCounts[$category] = ($categoryCounts[$category] ?? 0) + 1;
            $totalUnits += $quantity;

            $supplier = $suppliers->get((string) ($product['supplier_id'] ?? ''));

            $rows[] = [
                (string) ($product['sku'] ?? ''),
                (string) ($product['name'] ?? ''),
                $category,
                isset($product['price']) && $product['price'] !== '' ? round((float) $product['price'], 2) : null,
                $quantity,
                $reorderPoint,
                $status,
                $supplier ? (string) ($supplier['name'] ?? '') : '',
                (string) ($product['location'] ?? ''),
            ];
        }

        arsort($categoryCounts);

        $summary = [
            ['Metric', 'Value'],
            ['Exported at', now()->toISOString()],
            ['Total products', $products->count()],
            ['Total units', $totalUnits],
            [],
            ['Status', 'Products'],
        ];
        foreach ($statusCounts as $label => $count) {
            if ($count > 0) {
                $summary[] = [$label, $count];
            }
        }
        $summary[] = [];
        $summary[] = ['Category', 'Products'];
        foreach ($categoryCounts as $label => $count) {
            $summary[] = [$label, $count];
        }

        $bytes = $xlsx
            ->addSheet('Products', $rows)
            ->addSheet('Summary', $summary)
            ->build();

        $filename = 'stockroom-products-'.now()->format('Ymd-His').'.xlsx';

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /** @return array<int, string> lower-cased SKUs, empty = export all */
    private function requestedSkus(Request $request): array
    {
        $raw = $request->input('skus');
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($sku): string => mb_strtolower(trim((string) $sku)),
            $raw
        ), fn (string $sku): bool => $sku !== ''));
    }
}
