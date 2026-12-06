<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Event;

/**
 * An idea received an official response. Identifiers only.
 */
final readonly class IdeaResponded
{
    public function __construct(
        public string $ideaId,
    ) {
    }
}
