<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * The lock of the release is undone: its pre-orders are taken and changed again, until `$locksAt` when it is set.
 */
final readonly class ReleaseReopened implements DomainEvent
{
    public function __construct(
        public string $releaseKey,
        public DateTimeImmutable $at,
        public ?DateTimeImmutable $locksAt,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->at;
    }
}
