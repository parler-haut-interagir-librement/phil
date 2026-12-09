<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Application;

use Phil\TimelineBundle\Domain\ValueObject\Place;

/**
 * A place of a chronicle and the entries that happened there, in order.
 */
final readonly class PlaceEntries
{
    /**
     * @param non-empty-list<Item> $items
     */
    public function __construct(public Place $place, public array $items)
    {
    }
}
