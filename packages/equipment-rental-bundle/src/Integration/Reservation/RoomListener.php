<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Integration\Reservation;

use Phil\EquipmentRental\Exception\RentalException;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRentalBundle\Event\AccessoriesMissing;
use Phil\ReservationBundle\Domain\Event\ReservationCancelled;
use Phil\ReservationBundle\Domain\Event\ReservationConfirmed;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Confirms and cancels the accessories of a room with its reservation. A room that expires needs nothing: the hold of
 * its accessories expires by itself, and a room confirmed later takes them again when they are free.
 */
final readonly class RoomListener
{
    public function __construct(
        private RentalDesk $desk,
        private ?EventDispatcherInterface $events = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * The room is confirmed already when its accessories are refused: the staff is told, the reservation stands.
     */
    public function confirm(ReservationConfirmed $event): void
    {
        try {
            $this->desk->confirmFor($event->reservationId);
        } catch (RentalException) {
            $this->logger?->warning('The room {room} is reserved without its accessories, by the reservation {reservation}.', ['room' => $event->resourceId, 'reservation' => $event->reservationId]);
            $this->events?->dispatch(new AccessoriesMissing($event->reservationId));
        }
    }

    public function cancel(ReservationCancelled $event): void
    {
        $this->desk->cancelFor($event->reservationId);
    }
}
