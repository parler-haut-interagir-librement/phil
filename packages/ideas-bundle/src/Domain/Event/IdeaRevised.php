<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Event;

/**
 * The title or the text of an idea changed. Identifiers only.
 */
final readonly class IdeaRevised
{
    public function __construct(
        public string $ideaId,
    ) {
    }
}
