<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application\Contract;

use Phil\BookingBundle\Domain\ValueObject\Charge;

/**
 * Where the fees of late cancellations and no-shows are charged: the application's commerce side, such as a deposit
 * kept or a saved card charged. An implementation passes `Charge::idempotencyKey()` to its payment provider, so that a
 * no-show marked twice is charged once.
 */
interface AppointmentCharges
{
    public function charge(Charge $charge): void;
}
