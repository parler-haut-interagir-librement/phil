<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Event;

/**
 * An item was put on the roadmap of a board, in a column. Identifiers only.
 */
final readonly class ItemPlanned
{
    public function __construct(
        public string $itemId,
        public string $board,
        public string $horizon,
    ) {
    }
}
