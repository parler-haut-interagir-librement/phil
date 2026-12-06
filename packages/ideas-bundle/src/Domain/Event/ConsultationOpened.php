<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Event;

/**
 * A consultation opened: a choice among ideas, by a poll. Identifiers only.
 */
final readonly class ConsultationOpened
{
    public function __construct(
        public string $consultationId,
        public string $board,
    ) {
    }
}
