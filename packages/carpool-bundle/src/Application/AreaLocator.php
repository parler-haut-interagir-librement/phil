<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application;

use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\Geo\Exception\GeoException;
use Phil\Geo\Geocoding\Geocoder;

/**
 * Finds the rounded coordinates of an area by its name, when the application chose a geocoder. Without one, or when it
 * does not answer, the area has its name only.
 */
final readonly class AreaLocator
{
    public function __construct(
        private ?Geocoder $geocoder = null,
    ) {
    }

    /**
     * @throws InputRefused when the name is empty or too long
     */
    public function area(string $label, ?string $locale = null): Area
    {
        $area = new Area($label);

        if (!$this->geocoder instanceof Geocoder) {
            return $area;
        }

        try {
            $place = $this->geocoder->geocode($area->label(), $locale)[0] ?? null;
        } catch (GeoException) {
            return $area;
        }

        return new Area($label, $place?->coordinates);
    }
}
