<?php

declare(strict_types=1);

namespace Phil\ReadingProgress;

/**
 * A stored position found again in the current document: the position to resume at, or none when it is lost, and how
 * it was found.
 */
final readonly class Location
{
    public function __construct(
        public ?Position $position,
        public Anchoring $anchoring,
    ) {
    }

    public function isLost(): bool
    {
        return !$this->position instanceof Position;
    }
}
