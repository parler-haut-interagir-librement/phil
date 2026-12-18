<?php

declare(strict_types=1);

namespace Phil\Geo\Privacy;

use Countable;
use Override;
use Phil\Geo\Coordinates;
use Phil\Geo\Exception\InvalidCoordinates;

/**
 * The privacy zones that apply to a set of positions — one member's, or every member's of a map —: a position inside
 * any of them is hidden.
 */
final readonly class PrivacyZones implements Countable
{
    public const int MAX = 1000;

    /**
     * @param list<PrivacyZone> $zones
     */
    private function __construct(
        private array $zones,
    ) {
    }

    /**
     * @throws InvalidCoordinates when there are more than 1000 zones
     */
    public static function of(PrivacyZone ...$zones): self
    {
        if (\count($zones) > self::MAX) {
            throw InvalidCoordinates::zones(self::MAX);
        }

        return new self(array_values($zones));
    }

    public static function none(): self
    {
        return new self([]);
    }

    public function hides(Coordinates $position): bool
    {
        return array_any($this->zones, static fn (PrivacyZone $zone): bool => $zone->hides($position));
    }

    /**
     * The positions outside every zone, in their order.
     *
     * @param iterable<Coordinates> $positions
     *
     * @return iterable<Coordinates>
     */
    public function visible(iterable $positions): iterable
    {
        foreach ($positions as $position) {
            if (!$this->hides($position)) {
                yield $position;
            }
        }
    }

    #[Override]
    public function count(): int
    {
        return \count($this->zones);
    }
}
