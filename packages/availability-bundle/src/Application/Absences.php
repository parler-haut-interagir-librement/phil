<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application;

use Closure;
use Phil\Availability\Absence;
use Phil\Availability\Exception\AvailabilityException;
use Phil\Availability\Forwarder;
use Phil\Availability\OverlapAlert;
use Phil\AvailabilityBundle\Application\Exception\AbsenceConflict;
use Phil\AvailabilityBundle\Application\Exception\AbsenceNotFound;
use Phil\AvailabilityBundle\Domain\Event\AbsenceChanged;
use Phil\AvailabilityBundle\Domain\Event\AbsenceRecorded;
use Phil\AvailabilityBundle\Domain\Event\AbsenceRemoved;
use Phil\AvailabilityBundle\Domain\Event\ReservationsOverlapped;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\AvailabilityBundle\Domain\Repository\AbsenceRepository;
use Phil\AvailabilityBundle\Domain\ValueObject\AbsenceId;
use Phil\Reservation\Booking;
use Phil\ReservationBundle\Application\Exception\NotFound;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Records, changes and removes absences. Each one is written under the lock that reservations of the resource take, and
 * the reservations it overlaps are read under it too: a reservation made at the same instant is either told or refused,
 * never missed. No reservation is cancelled. The events leave once everything is written.
 */
final readonly class Absences
{
    public function __construct(
        private AbsenceRepository $absences,
        private ResourceRepository $resources,
        private ReservationRepository $reservations,
        private Forwarder $forwarder,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @throws NotFound              when a resource does not exist, or the one to ask instead takes no reservation
     * @throws AvailabilityException when a value is out of bounds
     */
    public function record(AbsenceDraft $draft): RecordedAbsence
    {
        $stored = $this->stored(AbsenceId::generate(), $draft);
        $alert = $this->exclusively($stored, function () use ($stored): ?OverlapAlert {
            $this->absences->save($stored);

            return $this->alert($stored);
        });

        $this->events?->dispatch(new AbsenceRecorded($stored->id()->toString(), $stored->resource()->id));

        return $this->recorded($stored, $alert);
    }

    /**
     * @param int $version the version read before the change
     *
     * @throws AbsenceNotFound       when it was removed
     * @throws AbsenceConflict       when it was changed since that version
     * @throws NotFound              when a resource does not exist, or the one to ask instead takes no reservation
     * @throws AvailabilityException when a value is out of bounds
     */
    public function change(AbsenceId $id, AbsenceDraft $draft, int $version): RecordedAbsence
    {
        $new = $this->stored($id, $draft);

        [$stored, $alert] = $this->exclusively($new, function () use ($id, $new, $version): array {
            $stored = $this->absences->hold($id) ?? throw AbsenceNotFound::of($id);

            if ($version !== $stored->version()) {
                throw AbsenceConflict::of($id);
            }

            $before = $stored->toAbsence();
            $stored->changeTo($new);
            $this->absences->save($stored);

            return [$stored, $this->alert($stored, $before)];
        });

        $this->events?->dispatch(new AbsenceChanged($id->toString(), $stored->resource()->id));

        return $this->recorded($stored, $alert);
    }

    /**
     * @throws AbsenceNotFound when it was already removed
     */
    public function remove(AbsenceId $id): void
    {
        $stored = $this->absences->get($id) ?? throw AbsenceNotFound::of($id);
        $resource = $stored->resource()->id;
        $this->absences->remove($stored);
        $this->events?->dispatch(new AbsenceRemoved($id->toString(), $resource));
    }

    /**
     * The reservations an absence overlaps now, those told before included; null for none.
     *
     * @throws AbsenceNotFound
     */
    public function overlapping(AbsenceId $id): ?OverlapAlert
    {
        return $this->alert($this->absences->get($id) ?? throw AbsenceNotFound::of($id));
    }

    /**
     * Holds the resource and the one to ask instead, whose row MySQL and MariaDB lock too for the foreign key. Always in the
     * same order: two people who name each other at the same instant wait instead of blocking each other.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    private function exclusively(StoredAbsence $absence, Closure $work): mixed
    {
        $resource = $absence->resource();
        $other = $absence->forwardTo();

        if (!$other instanceof BookableResource) {
            return $this->reservations->exclusively($resource, $work);
        }

        [$first, $second] = $resource->id < $other->id ? [$resource, $other] : [$other, $resource];

        return $this->reservations->exclusively($first, fn (): mixed => $this->reservations->exclusively($second, $work));
    }

    private function stored(AbsenceId $id, AbsenceDraft $draft): StoredAbsence
    {
        $resource = $this->resources->get($draft->resourceId) ?? throw NotFound::resource($draft->resourceId);
        $forwardTo = null;

        if (null !== $draft->forwardTo) {
            $forwardTo = $this->resources->get($draft->forwardTo);

            if (!$forwardTo instanceof BookableResource || !$forwardTo->isActive()) {
                throw NotFound::resource($draft->forwardTo);
            }
        }

        return StoredAbsence::of($id, $resource, $draft->interval, $draft->reason, $draft->showsReason, $draft->publicNote, $draft->privateNote, $forwardTo);
    }

    private function alert(StoredAbsence $stored, ?Absence $before = null): ?OverlapAlert
    {
        return OverlapAlert::of(
            $stored->toAbsence(),
            array_map(static fn (Reservation $reservation): Booking => $reservation->booking(), $this->reservations->holding($stored->resource(), $stored->interval(), $this->clock->now())),
            $before,
        );
    }

    private function recorded(StoredAbsence $stored, ?OverlapAlert $alert): RecordedAbsence
    {
        if ($alert instanceof OverlapAlert) {
            $this->events?->dispatch(new ReservationsOverlapped($stored->id()->toString(), $stored->resource()->id, $alert->bookingIds()));
        }

        return new RecordedAbsence($stored->id(), $alert, $this->forwarder->answer($stored->resource()->id, $stored->interval()));
    }
}
