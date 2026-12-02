<?php

declare(strict_types=1);

namespace Phil\Spaces\Event;

/**
 * Dispatched after a space changed the order of its tabs and the state was saved.
 */
final readonly class TabsReordered
{
    public function __construct(
        public string $spaceKind,
        public string $spaceId,
    ) {
    }
}
