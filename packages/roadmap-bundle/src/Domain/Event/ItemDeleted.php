<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Event;

/**
 * An item was deleted, with its links to ideas; the ideas stay. Identifiers only.
 */
final readonly class ItemDeleted
{
    public function __construct(
        public string $itemId,
        public string $board,
    ) {
    }
}
