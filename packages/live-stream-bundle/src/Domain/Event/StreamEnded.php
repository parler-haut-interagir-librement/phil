<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A stream went off the air: the moment to prepare its replay.
 */
final readonly class StreamEnded
{
    public function __construct(
        public string $streamId,
        public DateTimeImmutable $at,
    ) {
    }
}
