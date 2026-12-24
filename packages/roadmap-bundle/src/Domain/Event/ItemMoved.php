<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Event;

/**
 * An open item changed columns. Identifiers only.
 */
final readonly class ItemMoved
{
    public function __construct(
        public string $itemId,
        public string $from,
        public string $to,
    ) {
    }
}
