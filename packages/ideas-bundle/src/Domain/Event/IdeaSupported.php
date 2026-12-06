<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Event;

/**
 * A member supported an idea. Identifiers only.
 */
final readonly class IdeaSupported
{
    public function __construct(
        public string $ideaId,
        public string $member,
    ) {
    }
}
