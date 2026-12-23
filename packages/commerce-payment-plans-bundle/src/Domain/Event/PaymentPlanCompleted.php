<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain\Event;

/**
 * The last instalment is paid: the goods may leave.
 */
final readonly class PaymentPlanCompleted extends PaymentPlanEvent
{
}
