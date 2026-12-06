<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Event;

/**
 * A member submitted an idea to a board. Identifiers only.
 */
final readonly class IdeaSubmitted
{
    public function __construct(
        public string $ideaId,
        public string $board,
        public string $author,
    ) {
    }
}
