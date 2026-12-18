<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * The lock time shown to the buyers moved, or was set or cleared: the application may tell them.
 */
final readonly class ReleaseLockMoved implements DomainEvent
{
    public function __construct(
        public string $releaseKey,
        public ?DateTimeImmutable $previous,
        public ?DateTimeImmutable $locksAt,
        public DateTimeImmutable $at,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->at;
    }
}
