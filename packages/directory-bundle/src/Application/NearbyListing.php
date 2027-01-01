<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application;

use Phil\ContentBundle\Application\Publication\PublishedContent;
use Phil\DirectoryBundle\Domain\Capability\LocationCapable;
use Phil\Geo\Coordinates;
use Phil\Geo\Distance;

/**
 * A published listing that has a position, and how far it is from where the visitor asked, if they did.
 */
final readonly class NearbyListing
{
    public function __construct(
        public PublishedContent $listing,
        public Coordinates $position,
        public ?Distance $distance = null,
    ) {
    }

    /**
     * Those of the listings that have a position: from an origin, the nearest first; without one, in their order.
     *
     * @param list<PublishedContent> $listings
     *
     * @return list<self>
     */
    public static function among(array $listings, ?Coordinates $origin): array
    {
        $nearby = [];

        foreach ($listings as $listing) {
            $position = $listing->content instanceof LocationCapable ? $listing->content->getLocation() : null;

            if ($position instanceof Coordinates) {
                $nearby[] = new self($listing, $position, $origin?->distanceTo($position));
            }
        }

        // Without an origin every distance is null, and the sort keeps the order.
        usort($nearby, static fn (self $a, self $b): int => $a->distance?->meters <=> $b->distance?->meters);

        return $nearby;
    }

    public function isWithin(Distance $radius): bool
    {
        return !$this->distance instanceof Distance || $this->distance->compare($radius) <= 0;
    }
}
