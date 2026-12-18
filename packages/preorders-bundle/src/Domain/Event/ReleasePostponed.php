<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * The estimated date of the release moved: the application tells its buyers, who may withdraw.
 */
final readonly class ReleasePostponed implements DomainEvent
{
    public function __construct(
        public string $releaseKey,
        public DateTimeImmutable $previous,
        public DateTimeImmutable $expectedOn,
        public DateTimeImmutable $at,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->at;
    }
}
