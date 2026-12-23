<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain;

use DateTimeImmutable;
use Phil\Money\Money;

/**
 * One payment of a plan: its place, counted from 1, its amount and when it falls due. Fixed when the plan opens.
 */
final readonly class Instalment
{
    public function __construct(
        public int $position,
        public Money $amount,
        public DateTimeImmutable $dueAt,
    ) {
    }
}
