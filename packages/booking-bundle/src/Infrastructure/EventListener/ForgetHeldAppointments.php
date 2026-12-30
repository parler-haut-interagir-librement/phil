<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\EventListener;

use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\Repository\GuestAppointmentRepository;
use Phil\ReservationBundle\Domain\Event\HolderErasing;

/**
 * Deletes the names, the addresses and the notes of the appointments whose holder `phil/reservation-bundle` is about to
 * erase. The holder is kept by the reservation alone: erased first, it would leave appointments no request finds by the
 * identifier, and open them to a request made under their address.
 */
final readonly class ForgetHeldAppointments
{
    public function __construct(
        private GuestAppointmentRepository $guests,
    ) {
    }

    public function __invoke(HolderErasing $event): void
    {
        $this->guests->remove(...array_filter(array_map($this->guests->get(...), $event->reservationIds), static fn (?GuestAppointment $appointment): bool => $appointment instanceof GuestAppointment));
    }
}
