<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Event;

/**
 * A shipped or dropped item came back to a column of the roadmap. Identifiers only.
 */
final readonly class ItemReopened
{
    public function __construct(
        public string $itemId,
        public string $horizon,
    ) {
    }
}
