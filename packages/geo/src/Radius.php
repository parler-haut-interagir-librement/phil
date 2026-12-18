<?php

declare(strict_types=1);

namespace Phil\Geo;

use Closure;
use Phil\Geo\Exception\InvalidCoordinates;

/**
 * A circle a search is limited to: the places within a distance of a point, nearest first. The bounding box rules most
 * places out before any distance is computed, and gives a database index the latitudes and longitudes to narrow to.
 */
final readonly class Radius
{
    /** Half the Earth's circumference: no point on the Earth is farther from another. */
    public const float MAX_METERS = \M_PI * Coordinates::EARTH_RADIUS;

    public BoundingBox $box;

    private function __construct(
        public Coordinates $center,
        public Distance $distance,
    ) {
        $this->box = BoundingBox::around($center, $distance);
    }

    /**
     * @throws InvalidCoordinates when the distance is longer than half the Earth's circumference
     */
    public static function around(Coordinates $center, Distance $distance): self
    {
        if ($distance->meters > self::MAX_METERS) {
            throw InvalidCoordinates::radius($distance->meters, self::MAX_METERS);
        }

        return new self($center, $distance);
    }

    /**
     * Whether a point is within the distance, on the circle included.
     */
    public function contains(Coordinates $point): bool
    {
        return $this->box->contains($point) && $this->center->distanceTo($point)->compare($this->distance) <= 0;
    }

    /**
     * The items within the distance, nearest first, items at the same distance in their order.
     *
     * @template T
     *
     * @param iterable<T>                    $items
     * @param (Closure(T): Coordinates)|null $position where an item is; the item itself when null
     *
     * @return list<T>
     *
     * @throws InvalidCoordinates when an item, or what the closure gives for it, is not coordinates
     */
    public function filter(iterable $items, ?Closure $position = null): array
    {
        $kept = [];

        foreach ($items as $item) {
            $point = $position instanceof Closure ? $position($item) : $item;

            if (!$point instanceof Coordinates) {
                throw InvalidCoordinates::item();
            }

            if ($this->box->contains($point)) {
                $meters = $this->center->distanceTo($point)->meters;

                if ($meters <= $this->distance->meters) {
                    $kept[] = [$meters, $item];
                }
            }
        }

        // usort() is stable: the items at the same distance keep their order.
        usort($kept, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column($kept, 1);
    }
}
