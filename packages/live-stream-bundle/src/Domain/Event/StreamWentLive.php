<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A stream went on the air, or came back after a break: the moment to announce it to its followers.
 */
final readonly class StreamWentLive
{
    public function __construct(
        public string $streamId,
        public DateTimeImmutable $at,
        public bool $resumed,
    ) {
    }
}
