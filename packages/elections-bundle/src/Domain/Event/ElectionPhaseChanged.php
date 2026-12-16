<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Event;

/**
 * An election moved from one phase to the next: announced, nominations opened or closed, ballot opened or closed. Identifiers only.
 */
final readonly class ElectionPhaseChanged
{
    public function __construct(
        public string $electionId,
        public string $from,
        public string $to,
    ) {
    }
}
