<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain\Event;

use DateTimeImmutable;
use Phil\Money\Money;

/**
 * The charge of a due instalment was declined: what asks the buyer to fix their payment method before `$correctBy`,
 * after which the plan defaults.
 */
final readonly class InstalmentDeclined extends PaymentPlanEvent
{
    public function __construct(
        string $orderNumber,
        DateTimeImmutable $occurredAt,
        public int $position,
        public Money $amountDue,
        public DateTimeImmutable $correctBy,
    ) {
        parent::__construct($orderNumber, $occurredAt);
    }
}
