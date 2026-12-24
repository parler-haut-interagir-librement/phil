<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Event;

/**
 * An idea of phil/ideas-bundle was linked to an item, whose count now holds its supports. Identifiers only.
 */
final readonly class IdeaLinked
{
    public function __construct(
        public string $itemId,
        public string $ideaId,
    ) {
    }
}
