<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Event;

/**
 * An idea reached the supports of its board's response threshold, for the first time: it awaits a response. Identifiers only.
 */
final readonly class ResponseThresholdReached
{
    public function __construct(
        public string $ideaId,
        public string $board,
    ) {
    }
}
