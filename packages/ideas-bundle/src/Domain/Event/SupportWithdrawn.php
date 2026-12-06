<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Event;

/**
 * A member withdrew their support of an idea. Identifiers only.
 */
final readonly class SupportWithdrawn
{
    public function __construct(
        public string $ideaId,
        public string $member,
    ) {
    }
}
