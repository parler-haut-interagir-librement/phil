<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Event;

/**
 * An idea no longer belongs to an item: unlinked by an editor, merged into another idea, or deleted. Identifiers only.
 */
final readonly class IdeaUnlinked
{
    public function __construct(
        public string $itemId,
        public string $ideaId,
    ) {
    }
}
