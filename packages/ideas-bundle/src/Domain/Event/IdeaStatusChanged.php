<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Event;

/**
 * The status of an idea changed; a reason, when given, became its response. Identifiers only.
 */
final readonly class IdeaStatusChanged
{
    public function __construct(
        public string $ideaId,
        public string $from,
        public string $to,
    ) {
    }
}
