<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Event;

/**
 * The title or the summary of an item changed. Identifiers only.
 */
final readonly class ItemRevised
{
    public function __construct(
        public string $itemId,
    ) {
    }
}
