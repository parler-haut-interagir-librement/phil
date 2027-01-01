<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Integration\Reservation;

use DateTimeImmutable;
use DateTimeInterface;
use Phil\EquipmentRental\Exception\RentalException;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRentalBundle\Event\AccessoriesMissing;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Application\Exception\NotFound;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

/**
 * Reserves a room of `phil/reservation-bundle` with its accessories: both, or none. `RoomListener` then confirms and
 * cancels the accessories with the room.
 */
final readonly class RoomRentals
{
    public function __construct(
        private Reservations $reservations,
        private ReservationRepository $repository,
        private RentalDesk $desk,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Holds the room, then its accessories: those required, and those chosen among the others.
     *
     * @param string       $holder who reserves, by the identifier the application gives, never an e-mail address
     * @param list<string> $chosen the equipments chosen among the accessories that are not required
     *
     * @throws Throwable what the room or the accessories refuse; nothing is then held
     */
    public function hold(string $room, DateTimeInterface $start, DateTimeInterface $end, string $holder, array $chosen = [], int $quantity = 1): Reservation
    {
        $reservation = $this->reservations->hold($room, $start, $end, $quantity, $holder);

        try {
            $this->desk->bookAccessories($room, $reservation->id, $reservation->interval(), $holder, $chosen, true);
        } catch (Throwable $throwable) {
            $this->reservations->cancel($reservation->id);

            throw $throwable;
        }

        return $reservation;
    }

    /**
     * Moves the accessories, then the room. They go back to their first span when the room does not move; when someone
     * took them in the meantime, `AccessoriesMissing` says so.
     *
     * @throws NotFound  when the reservation does not exist
     * @throws Throwable what the accessories or the room refuse; the room did not move
     */
    public function reschedule(string $reservation, DateTimeInterface $start, DateTimeInterface $end, ?int $quantity = null): Reservation
    {
        $former = ($this->repository->get($reservation) ?? throw NotFound::reservation($reservation))->interval();
        $this->desk->rescheduleFor($reservation, new Interval(DateTimeImmutable::createFromInterface($start), DateTimeImmutable::createFromInterface($end)));

        try {
            return $this->reservations->reschedule($reservation, $start, $end, $quantity);
        } catch (Throwable $throwable) {
            try {
                $this->desk->rescheduleFor($reservation, $former);
            } catch (RentalException) {
                $this->events?->dispatch(new AccessoriesMissing($reservation));
            }

            throw $throwable;
        }
    }
}
