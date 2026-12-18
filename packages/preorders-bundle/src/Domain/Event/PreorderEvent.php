<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * What became of a pre-order, dispatched once the store kept it. Short and without personal data: the order number
 * leads to the rest.
 */
abstract readonly class PreorderEvent implements DomainEvent
{
    final public function __construct(
        public string $orderNumber,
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
