<?php

namespace Tests\Unit;

use App\Services\FirestoreStore;
use App\Services\FirestoreValue;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class FirestoreStoreTest extends TestCase
{
    public function test_firestore_values_round_trip_arrays_maps_nulls_and_timestamps(): void
    {
        $store = new FirestoreStore();
        $values = [
            'tags' => ['hardware', 'priority'],
            'metadata' => ['source' => 'manual', 'verified' => true],
            'empty_list' => [],
            'optional' => null,
            'created_at' => new DateTimeImmutable('2026-12-09T17:34:33+08:00'),
        ];

        $encoded = $this->invoke($store, 'encodeFields', [$values]);
        $decoded = $this->invoke($store, 'decodeFields', [$encoded]);

        $this->assertSame(['arrayValue' => [
            'values' => [
                ['stringValue' => 'hardware'],
                ['stringValue' => 'priority'],
            ],
        ]], $encoded['tags']);
        $this->assertSame(['mapValue' => ['fields' => [
            'source' => ['stringValue' => 'manual'],
            'verified' => ['booleanValue' => true],
        ]]], $encoded['metadata']);
        $this->assertSame([], $decoded['empty_list']);
        $this->assertNull($decoded['optional']);
        $this->assertSame('2026-12-09T17:34:33.000000+08:00', $decoded['created_at']);
        $this->assertSame(['hardware', 'priority'], $decoded['tags']);
        $this->assertSame($values['metadata'], $decoded['metadata']);
    }

    public function test_firestore_special_field_types_are_decoded(): void
    {
        $store = new FirestoreStore();
        $decoded = $this->invoke($store, 'decodeFields', [[
            'reference' => ['referenceValue' => 'projects/demo/databases/(default)/documents/products/sku-1'],
            'location' => ['geoPointValue' => ['latitude' => '14.65', 'longitude' => '120.95']],
            'payload' => ['bytesValue' => base64_encode('inventory')],
        ]]);

        $this->assertSame('projects/demo/databases/(default)/documents/products/sku-1', $decoded['reference']);
        $this->assertSame(['latitude' => 14.65, 'longitude' => 120.95], $decoded['location']);
        $this->assertSame('inventory', $decoded['payload']);
    }

    public function test_firestore_special_field_types_are_encoded(): void
    {
        $store = new FirestoreStore();
        $encoded = $this->invoke($store, 'encodeFields', [[
            'reference' => FirestoreValue::reference('projects/demo/databases/(default)/documents/products/sku-1'),
            'location' => FirestoreValue::geoPoint(14.65, 120.95),
            'payload' => FirestoreValue::bytes('inventory'),
        ]]);

        $this->assertSame(
            ['referenceValue' => 'projects/demo/databases/(default)/documents/products/sku-1'],
            $encoded['reference']
        );
        $this->assertSame(['geoPointValue' => ['latitude' => 14.65, 'longitude' => 120.95]], $encoded['location']);
        $this->assertSame(['bytesValue' => base64_encode('inventory')], $encoded['payload']);
    }

    private function invoke(FirestoreStore $store, string $methodName, array $arguments): mixed
    {
        $method = new ReflectionMethod($store, $methodName);

        return $method->invokeArgs($store, $arguments);
    }
}
