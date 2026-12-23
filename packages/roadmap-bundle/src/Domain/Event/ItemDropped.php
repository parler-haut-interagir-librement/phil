<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Event;

/**
 * An item left the roadmap without shipping; its reason is public. The ideas linked to it are named. Identifiers only.
 */
final readonly class ItemDropped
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
