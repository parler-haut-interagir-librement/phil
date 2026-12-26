<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Event;

use Phil\BookingBundle\Domain\CancellationReason;

/**
 * An appointment of the page cancelled, by the person who booked it or by the organiser.
 */
final readonly class AppointmentCancelled
{
    public function __construct(
        public string $reservationId,
        public string $type,
        public bool $byOrganiser,
        public ?CancellationReason $reason,
    ) {
    }
}
