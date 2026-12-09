<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

use DateTimeImmutable;

/**
 * What became of a pre-order, dispatched once the store kept it. Short and without personal data: the order number
 * leads to the rest.
 */
abstract readonly class PreorderEvent
{
    final public function __construct(
        public string $orderNumber,
        public string $releaseKey,
        public DateTimeImmutable $at,
    ) {
    }
}
