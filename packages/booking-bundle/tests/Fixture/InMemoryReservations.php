<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Fixture;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Phil\ReservationBundle\Domain\Status\ReservationStatus;

/**
 * The reservations in an array, enough for `Reservations` to check, book and cancel.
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
        $period = new Interval($from, $until);

        return array_values(array_filter($this->reservations, static fn (Reservation $reservation): bool => (!$resource instanceof BookableResource || $reservation->resource() === $resource) && \in_array($reservation->status(), [ReservationStatus::Held, ReservationStatus::Confirmed], true) && $reservation->interval()->overlaps($period)));
    }

    #[Override]
    public function expiredHolds(DateTimeImmutable $now, int $limit): array
    {
        return [];
    }

    #[Override]
    public function upcoming(DateTimeImmutable $now, DateTimeImmutable $until, int $limit): array
    {
        return [];
    }

    #[Override]
    public function exclusively(BookableResource $resource, Closure $work): mixed
    {
        return $work();
    }
}
