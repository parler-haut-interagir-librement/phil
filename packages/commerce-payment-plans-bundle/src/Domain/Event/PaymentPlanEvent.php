<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * Something that happened to the payment plan of an order. Events carry identifiers and amounts only; a listener reads
 * the plan from `PaymentPlanRepository`.
 */
abstract readonly class PaymentPlanEvent implements DomainEvent
{
    public function __construct(
        public string $orderNumber,
        public DateTimeImmutable $occurredAt,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
