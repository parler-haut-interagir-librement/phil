<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use LogicException;
use Override;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Phil\ReservationBundle\Domain\Status\ReservationStatus;

/**
 * The reservations of the rooms in an array: what `Reservations` of phil/reservation-bundle needs for one room at a time.
 */
final class InMemoryReservations implements ReservationRepository
{
    /** @var array<string, Reservation> */
    private array $reservations = [];

    #[Override]
    public function get(string $id): ?Reservation
    {
        return $this->reservations[$id] ?? null;
    }

    #[Override]
    public function save(Reservation $reservation): void
    {
        $this->reservations[$reservation->id] = $reservation;
    }

    #[Override]
    public function holding(BookableResource $resource, Interval $span, DateTimeImmutable $now): array
    {
        return array_values(array_filter($this->reservations, static fn (Reservation $reservation): bool => $reservation->resource() === $resource && $reservation->holdsUnits($now) && $reservation->interval()->overlaps($span)));
    }

    #[Override]
    public function between(DateTimeImmutable $from, DateTimeImmutable $until, int $limit, ?BookableResource $resource = null): array
    {
        throw new LogicException('Not read by the tests.');
    }

    #[Override]
    public function expiredHolds(DateTimeImmutable $now, int $limit): array
    {
        return array_values(array_filter($this->reservations, static fn (Reservation $reservation): bool => ReservationStatus::Held === $reservation->status() && !$reservation->holdsUnits($now)));
    }

    #[Override]
    public function upcoming(DateTimeImmutable $now, DateTimeImmutable $until, int $limit): array
    {
        throw new LogicException('Not read by the tests.');
    }

    #[Override]
    public function exclusively(BookableResource $resource, Closure $work): mixed
    {
        return $work();
    }
}
