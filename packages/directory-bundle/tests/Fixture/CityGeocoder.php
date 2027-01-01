<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Fixture;

use Override;
use Phil\Geo\Coordinates;
use Phil\Geo\Exception\GeocodingFailed;
use Phil\Geo\Geocoding\Geocoder;
use Phil\Geo\Geocoding\Place;
use ReflectionClass;

/**
 * A geocoder that knows Laval, and fails for the city named `Panne`.
 */
final class CityGeocoder implements Geocoder
{
    #[Override]
    public function geocode(string $address, ?string $locale = null): array
    {
        return match ($address) {
            'Laval' => [new Place(Coordinates::of(45.6066, -73.7124), 'test')],
            'Panne' => throw new ReflectionClass(GeocodingFailed::class)->newInstanceWithoutConstructor(),
            default => [],
        };
    }

    #[Override]
    public function reverse(Coordinates $at, ?string $locale = null): array
    {
        return [];
    }
}
