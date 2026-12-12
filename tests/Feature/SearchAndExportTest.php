<?php

namespace Tests\Feature;

use App\Services\FirestoreStore;
use Mockery;
use Tests\TestCase;

class SearchAndExportTest extends TestCase
{
    private function bindFirestore(): void
    {
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('find')->with('settings', 'system')->andReturn(['low_stock_threshold' => 10]);
        $firestore->shouldReceive('all')->with('products')->andReturn([
            ['id' => 'p1', 'name' => 'Widget', 'sku' => 'SKU-1', 'category' => 'Hardware', 'quantity' => 5, 'reorder_point' => 10, 'price' => 12.5, 'location' => 'A1', 'supplier_id' => 's1'],
            ['id' => 'p2', 'name' => 'Gadget', 'sku' => 'SKU-2', 'category' => 'Electronics', 'quantity' => 50, 'reorder_point' => 10, 'price' => 20, 'location' => 'A2', 'supplier_id' => 's1'],
        ]);
        $firestore->shouldReceive('all')->with('suppliers')->andReturn([
            ['id' => 's1', 'name' => 'Acme Supply', 'email' => 'sales@acme.test', 'supplied_items' => 'Widgets'],
        ]);
        $firestore->shouldReceive('all')->with('purchase_orders')->andReturn([
            ['id' => 'po-1', 'product_name' => 'Widget', 'sku' => 'SKU-1', 'supplier_name' => 'Acme Supply', 'status' => 'pending', 'created_at' => now()->toISOString()],
        ]);
        $this->app->instance(FirestoreStore::class, $firestore);
    }

    public function test_system_search_matches_products_suppliers_and_orders(): void
    {
        $this->bindFirestore();

        $this->withSession(['onepass_user' => ['sub' => 'm1']])
            ->getJson('/api/search?q=wid')
            ->assertOk()
            ->assertJsonPath('products.0.name', 'Widget')
            ->assertJsonPath('products.0.sku', 'SKU-1')
            ->assertJsonPath('suppliers.0.name', 'Acme Supply')
            ->assertJsonPath('purchase_orders.0.id', 'po-1');

        $this->withSession(['onepass_user' => ['sub' => 'm1']])
            ->getJson('/api/search?q=')
            ->assertOk()
            ->assertJsonPath('products', [])
            ->assertJsonPath('suppliers', []);
    }

    public function test_search_requires_authentication(): void
    {
        $this->getJson('/api/search?q=wid')->assertRedirect();
    }

    public function test_export_generates_a_real_spreadsheet(): void
    {
        $this->bindFirestore();

        $response = $this->withSession(['onepass_user' => ['sub' => 'm1']])
            ->get('/products/export.xlsx?skus=SKU-1');

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', $response->headers->get('Content-Type'));

        $entries = $this->unzipEntries($response->getContent());
        $this->assertArrayHasKey('xl/workbook.xml', $entries);
        $this->assertArrayHasKey('xl/worksheets/sheet1.xml', $entries);
        $this->assertArrayHasKey('xl/worksheets/sheet2.xml', $entries);
        $this->assertStringContainsString('Widget', $entries['xl/worksheets/sheet1.xml']);
        $this->assertStringNotContainsString('Gadget', $entries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('Total products', $entries['xl/worksheets/sheet2.xml']);
    }

    /**
     * Minimal ZIP local-header walker (the test env has no ZipArchive).
     *
     * @return array<string, string>
     */
    private function unzipEntries(string $bytes): array
    {
        $this->assertStringStartsWith("PK\x03\x04", $bytes);
        $entries = [];
        $offset = 0;
        $length = strlen($bytes);
        while ($offset + 30 <= $length && substr($bytes, $offset, 4) === "PK\x03\x04") {
            $header = unpack('Vsig/vver/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/vexlen', substr($bytes, $offset, 30));
            $name = substr($bytes, $offset + 30, $header['nlen']);
            $dataOffset = $offset + 30 + $header['nlen'] + $header['exlen'];
            $entries[$name] = substr($bytes, $dataOffset, $header['csize']);
            $offset = $dataOffset + $header['csize'];
        }

        return $entries;
    }
}
