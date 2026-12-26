<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\ValueObject;

use Phil\BookingBundle\Domain\ChargeReason;
use Phil\Money\Money;

/**
 * A fee owed for an appointment, as the commerce side receives it.
 */
final readonly class Charge
{
    public function __construct(
        public ChargeReason $reason,
        public string $reservationId,
        public ?string $holder,
        public Money $amount,
    ) {
    }

    /**
     * The same for every attempt at the same fee: a payment provider that receives it twice charges once.
     */
    public function idempotencyKey(): string
    {
        return 'booking-'.$this->reason->value.'-'.$this->reservationId;
    }
}
