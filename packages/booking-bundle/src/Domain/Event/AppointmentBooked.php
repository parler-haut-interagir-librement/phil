<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Event;

/**
 * An appointment booked on the page, by a private link or from a proposal, its deposit paid if it has one: the moment
 * to write to the person. It carries identifiers only; `GuestLinks::appointment()` gives the address of its page.
 */
final readonly class AppointmentBooked
{
    public function __construct(
        public string $reservationId,
        public string $type,
    ) {
    }
}
