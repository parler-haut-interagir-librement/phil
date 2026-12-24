<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain\Event;

/**
 * An order is now paid in instalments: what sends the buyer their schedule.
 */
final readonly class PaymentPlanOpened extends PaymentPlanEvent
{
}
