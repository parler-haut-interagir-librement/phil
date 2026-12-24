<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain\Event;

/**
 * An instalment was still unpaid at the end of its correction period: the goods put aside are released, and what was paid is the application's to refund or keep, as its conditions of sale say.
 */
final readonly class PaymentPlanDefaulted extends PaymentPlanEvent
{
}
