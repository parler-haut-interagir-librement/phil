<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Event;

/**
 * A duplicate was merged into another idea, which received its supports; the application moves its followers. Identifiers only.
 */
final readonly class IdeaMerged
{
    public function __construct(
        public string $ideaId,
        public string $intoId,
    ) {
    }
}
