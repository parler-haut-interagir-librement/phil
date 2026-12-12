<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

use DateTimeImmutable;

/**
 * The lock time shown to the buyers moved, or was set or cleared: the application may tell them.
 */
final readonly class ReleaseLockMoved
{
    public function __construct(
        public string $releaseKey,
        public ?DateTimeImmutable $previous,
        public ?DateTimeImmutable $locksAt,
    ) {
    }
}
