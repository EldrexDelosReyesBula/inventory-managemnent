<?php

namespace App\Services;

final readonly class FirestoreValue
{
    private function __construct(public string $type, public mixed $value)
    {
    }

    public static function reference(string $resourceName): self
    {
        return new self('reference', $resourceName);
    }

    public static function geoPoint(float $latitude, float $longitude): self
    {
        return new self('geo_point', ['latitude' => $latitude, 'longitude' => $longitude]);
    }

    public static function bytes(string $value): self
    {
        return new self('bytes', $value);
    }
}
