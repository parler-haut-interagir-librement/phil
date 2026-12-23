<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain\Event;

/**
 * The plan was given up before it was paid in full: what was paid is the application's to refund.
 */
final readonly class PaymentPlanCancelled extends PaymentPlanEvent
{
}
