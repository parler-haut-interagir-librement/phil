<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\ValueObject;

use Phil\Money\Money;

/**
 * What is paid before an appointment is booked, as the commerce side receives it.
 */
final readonly class Deposit
{
    public function __construct(
        public string $reservationId,
        public string $type,
        public Money $amount,
        public string $email,
    ) {
    }

    /**
     * The same for every attempt at the same payment.
     */
    public function paymentKey(): string
    {
        return 'booking-deposit-'.$this->reservationId;
    }

    /**
     * The same for every attempt at the same refund.
     */
    public function refundKey(): string
    {
        return 'booking-deposit-refund-'.$this->reservationId;
    }
}
