<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\Location;

/**
 * Where a searcher is ready to meet: online, in one area, or in one area or online.
 *
 * An area is matched on its public label only, never on the exact place a listing keeps for accepted respondents: two
 * labels meet when they are the same once case-folded, so that "Montréal" meets "MONTRÉAL".
 */
final readonly class PlacePreference
{
    private function __construct(
        public ?string $area,
        public bool $online,
    ) {
    }

    public static function online(): self
    {
        return new self(null, true);
    }

    /**
     * @throws InvalidListing when the area is not a place a listing could carry
     */
    public static function near(string $area): self
    {
        return new self(self::area($area), false);
    }

    /**
     * @throws InvalidListing when the area is not a place a listing could carry
     */
    public static function nearOrOnline(string $area): self
    {
        return new self(self::area($area), true);
    }

    public function admits(Location $location): bool
    {
        if ($location->isOnline()) {
            return $this->online;
        }

        return null !== $this->area && null !== $location->area && self::key($location->area) === self::key($this->area);
    }

    /**
     * The area folded as a listing's is, so that a store compares labels the same way.
     */
    public function areaKey(): ?string
    {
        return null === $this->area ? null : self::key($this->area);
    }

    /**
     * The key a store indexes a listing's area under, to compare it with {@see self::areaKey()}.
     */
    public static function key(string $area): string
    {
        return mb_convert_case($area, \MB_CASE_FOLD, 'UTF-8');
    }

    private static function area(string $area): string
    {
        return (string) Location::area($area)->area;
    }
}
