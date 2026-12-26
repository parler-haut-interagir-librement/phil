<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\EventListener;

use Phil\BookingBundle\Application\GuestBookings;
use Phil\ReservationBundle\Domain\Event\ReservationExpired;

/**
 * Gives back what an appointment of the page had taken when its hold expires, as `phil/reservation-bundle` tells.
 */
final readonly class ReleaseExpiredHold
{
    public function __construct(
        private GuestBookings $bookings,
    ) {
    }

    public function __invoke(ReservationExpired $event): void
    {
        $this->bookings->release($event->reservationId);
    }
}
