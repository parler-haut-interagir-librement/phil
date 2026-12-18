<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * The release came out; its pre-orders are billed in batches after it.
 */
final readonly class ReleaseOut implements DomainEvent
{
    public function __construct(
        public string $releaseKey,
        public DateTimeImmutable $at,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->at;
    }
}
