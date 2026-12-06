<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Event;

/**
 * An idea was deleted, with its supports and its updates. Identifiers only.
 */
final readonly class IdeaDeleted
{
    public function __construct(
        public string $ideaId,
        public string $board,
    ) {
    }
}
