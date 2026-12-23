<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain\Event;

use DateTimeImmutable;

/**
 * The payments of the order now cover an instalment: what sends the buyer a receipt with what is left.
 */
final readonly class InstalmentPaid extends PaymentPlanEvent
{
    public function __construct(
        string $orderNumber,
        DateTimeImmutable $occurredAt,
        public int $position,
    ) {
        parent::__construct($orderNumber, $occurredAt);
    }
}
