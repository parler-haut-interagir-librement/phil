<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain;

/**
 * Why an appointment is charged outside its price. The values go into the idempotency key of the charge.
 */
enum ChargeReason: string
{
    case LateCancellation = 'late-cancellation';

    case NoShow = 'no-show';
}
