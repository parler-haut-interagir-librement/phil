<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Event;

/**
 * An item shipped in a release. The ideas linked to it are named, so that the application tells their supporters and
 * followers. Identifiers only.
 */
final readonly class ItemShipped
{
    /**
     * @param list<string> $ideaIds the ideas linked to the item
     */
    public function __construct(
        public string $itemId,
        public array $ideaIds,
    ) {
    }
}
