<?php

namespace Tests\Feature;

use App\Services\FirestoreStore;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FirestoreCommitTest extends TestCase
{
    public function test_stock_and_purchase_order_use_the_original_snapshot_preconditions(): void
    {
        config([
            'cache.default' => 'array',
            'services.firebase.project_id' => 'inventory-test',
            'services.firebase.database' => '(default)',
            'services.firebase.credentials' => json_encode(['client_email' => 'test@example.test']),
        ]);
        Cache::put('firebase_firestore_access_token', 'test-token', now()->addMinutes(10));

        $root = 'https://firestore.googleapis.com/v1/projects/inventory-test/databases/%28default%29/documents';
        Http::fake([
            $root.'/products/product-1' => Http::response([
                'name' => 'projects/inventory-test/databases/(default)/documents/products/product-1',
                'updateTime' => 'product-current-time',
            ]),
            $root.'/purchase_orders/order-1' => Http::response([
                'name' => 'projects/inventory-test/databases/(default)/documents/purchase_orders/order-1',
                'updateTime' => 'order-current-time',
            ]),
            $root.':commit' => Http::response([]),
        ]);

        app(FirestoreStore::class)->recordMovement(
            [
                'id' => 'product-1',
                '__firestore_update_time' => 'product-original-time',
                'name' => 'Campus Laptop',
                'quantity' => 19,
            ],
            ['product_id' => 'product-1', 'type' => 'in', 'quantity' => 7],
            [
                'id' => 'order-1',
                'expected_update_time' => 'order-original-time',
                'fields' => ['received_quantity' => 10, 'status' => 'received'],
            ],
            [
                'type' => 'stock_in',
                'title' => 'Stock In: Campus Laptop',
                'created_at' => '2026-12-09T10:00:00Z',
                'read_at' => null,
            ]
        );

        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), ':commit')) {
                return false;
            }

            $writes = $request->data()['writes'];

            return $writes[0]['currentDocument']['updateTime'] === 'product-original-time'
                && ! array_key_exists('__firestore_update_time', $writes[0]['update']['fields'])
                && $writes[2]['currentDocument']['updateTime'] === 'order-original-time'
                && str_contains($writes[3]['update']['name'], '/notifications/')
                && $writes[3]['currentDocument']['exists'] === false
                && $writes[3]['update']['fields']['type']['stringValue'] === 'stock_in'
                && isset($writes[3]['update']['fields']['movement_id']['stringValue']);
        });
    }
}
