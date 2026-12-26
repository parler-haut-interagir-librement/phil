<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Phil\BookingBundle\Application\Contract\AppointmentCharges;
use Phil\BookingBundle\Application\Contract\AwayPeriods;
use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Domain\ChargeReason;
use Phil\BookingBundle\Domain\ValueObject\AppointmentType;
use Phil\BookingBundle\Domain\ValueObject\AwayPeriod;
use Phil\BookingBundle\Domain\ValueObject\Charge;
use Phil\Money\Money;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Application\Exception\NotFound;
use Phil\ReservationBundle\Application\Exception\ReservationRefused;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Phil\ReservationBundle\Domain\Status\ReservationStatus;
use Psr\Clock\ClockInterface;

/**
 * Appointments as reservations of one unit of a type's resource: `Reservations` checks, locks and saves them; this
 * service adds the lengths a type offers and its cancellation policy, and sends the fees it declares to the commerce
 * side.
 */
final readonly class Appointments
{
    /** The most starts one call of `slots()` lists. */
    public const int MAX_SLOTS = 1_000;

    public function __construct(
        private Reservations $reservations,
        private ReservationRepository $repository,
        private ResourceRepository $resources,
        private AppointmentTypes $types,
        private ClockInterface $clock,
        private ?AppointmentCharges $charges = null,
        private ?AwayPeriods $away = null,
    ) {
    }

    /**
     * The starts free in a period for an appointment of a length the type offers, on the type's step, those that meet a
     * time away left out.
     *
     * @param ?int $minutes the length, the type's first one when left out
     *
     * @return list<Interval>
     *
     * @throws AppointmentRefused when the type does not exist or does not offer the length
     * @throws NotFound           when the type's resource does not exist or takes no reservation
     */
    public function slots(string $type, DateTimeInterface $from, DateTimeInterface $until, ?int $minutes = null, int $limit = 100): array
    {
        $appointmentType = $this->types->get($type);
        $length = $this->length($appointmentType, $minutes);
        $resource = $this->resource($appointmentType);
        $away = $this->away?->during($resource->id, $this->interval($resource, $from, $until)) ?? [];
        // The starts left out do not count toward the limit: with a time away, all are read first.
        $slots = $this->reservations->slots($resource->id, $from, $until, $length, step: $appointmentType->step, limit: [] === $away ? $limit : self::MAX_SLOTS);

        $free = array_filter($slots, static fn (Interval $slot): bool => !array_any($away, static fn (AwayPeriod $period): bool => $period->interval->overlaps($slot)));

        return \array_slice($free, 0, max(0, $limit));
    }

    /**
     * Whether an appointment could be booked now at a start.
     *
     * @param ?int $minutes the length, the type's first one when left out
     *
     * @throws AppointmentRefused when the type does not exist or does not offer the length
     * @throws NotFound           when the type's resource does not exist or takes no reservation
     */
    public function isFree(string $type, DateTimeInterface $start, ?int $minutes = null): bool
    {
        $appointmentType = $this->types->get($type);
        $minutes = $this->length($appointmentType, $minutes);

        try {
            [$resource, $end] = $this->request($appointmentType, $start, $minutes);
        } catch (AppointmentRefused) {
            return false;
        }

        return $this->reservations->check($resource->id, $start, $end)->allowed();
    }

    /**
     * An appointment booked at once.
     *
     * @throws AppointmentRefused when the type does not exist or does not offer the length, or when the start is off its
     *                            step or meets a time away
     * @throws NotFound           when the type's resource does not exist or takes no reservation
     * @throws ReservationRefused when the resource refuses the start
     */
    public function book(string $type, DateTimeInterface $start, ?int $minutes = null, ?string $holder = null): Reservation
    {
        [$resource, $end] = $this->request($this->types->get($type), $start, $minutes);

        return $this->reservations->book($resource->id, $start, $end, holder: $holder);
    }

    /**
     * An appointment kept for the resource's hold time, while it is paid or confirmed by email; `Reservations::confirm()`
     * books it.
     *
     * @throws AppointmentRefused when the type does not exist or does not offer the length, or when the start is off its
     *                            step or meets a time away
     * @throws NotFound           when the type's resource does not exist or takes no reservation
     * @throws ReservationRefused when the resource refuses the start
     */
    public function hold(string $type, DateTimeInterface $start, ?int $minutes = null, ?string $holder = null): Reservation
    {
        [$resource, $end] = $this->request($this->types->get($type), $start, $minutes);

        return $this->reservations->hold($resource->id, $start, $end, holder: $holder);
    }

    /**
     * Moves an appointment to another start, its length kept, while its notice allows.
     *
     * @throws AppointmentRefused when the type does not exist, the reservation is not of it, the type is not moved, the
     *                            notice is past, or the new start is off the step or meets a time away
     * @throws NotFound           when the reservation does not exist
     * @throws ReservationRefused when the resource refuses the new start
     */
    public function reschedule(string $type, string $reservation, DateTimeInterface $start): Reservation
    {
        [$appointmentType, $appointment] = $this->appointment($type, $reservation);
        $policy = $appointmentType->cancellation;

        if (!$policy->reschedulable) {
            throw AppointmentRefused::notReschedulable($appointmentType->id);
        }

        if ($policy->isLate($appointment->interval(), $this->clock->now())) {
            throw AppointmentRefused::tooLateToReschedule($appointment->id);
        }

        if (!$appointment->resource()->isActive()) {
            throw NotFound::resource($appointment->resource()->id);
        }

        $seconds = $appointment->interval()->seconds();
        $end = $this->end($start, $seconds);
        $this->assertOffered($appointmentType, $appointment->resource(), $start, $end, $appointmentType->step ?? intdiv($seconds, 60));

        return $this->reservations->reschedule($appointment->id, $start, $end);
    }

    /**
     * Cancels an appointment, and charges the late fee its policy declares when a booked appointment is cancelled by
     * its holder past the notice. An appointment cancelled by the organiser is never charged, nor one already paid for
     * by a deposit or a prepaid session, which stands for the fee.
     *
     * @return ?Charge the fee charged, if any
     *
     * @throws AppointmentRefused when the type does not exist or the reservation is not of it
     * @throws NotFound           when the reservation does not exist
     */
    public function cancel(string $type, string $reservation, bool $byOrganiser = false, bool $prepaid = false): ?Charge
    {
        [$appointmentType, $appointment] = $this->appointment($type, $reservation);
        $fee = $byOrganiser || $prepaid || ReservationStatus::Confirmed !== $appointment->status()
            ? null
            : $appointmentType->cancellation->cancellationFee($appointment->interval(), $this->clock->now());

        $this->reservations->cancel($appointment->id);

        return $this->charge(ChargeReason::LateCancellation, $appointment, $fee);
    }

    /**
     * Records that the holder of a booked appointment did not come, and charges the no-show fee its policy declares.
     * The appointment keeps its units: the time it held is gone. One already paid for is not charged again.
     *
     * @return ?Charge the fee charged, if any
     *
     * @throws AppointmentRefused when the type does not exist, the reservation is not of it, is not booked or has not
     *                            started
     * @throws NotFound           when the reservation does not exist
     */
    public function noShow(string $type, string $reservation, bool $prepaid = false): ?Charge
    {
        [$appointmentType, $appointment] = $this->appointment($type, $reservation);

        if (ReservationStatus::Confirmed !== $appointment->status()) {
            throw AppointmentRefused::notConfirmed($appointment->id);
        }

        if ($this->clock->now()->getTimestamp() < $appointment->interval()->from) {
            throw AppointmentRefused::notStarted($appointment->id);
        }

        return $this->charge(ChargeReason::NoShow, $appointment, $prepaid ? null : $appointmentType->cancellation->noShowFee);
    }

    /**
     * @return array{AppointmentType, Reservation}
     */
    private function appointment(string $type, string $reservation): array
    {
        $appointmentType = $this->types->get($type);
        $appointment = $this->repository->get($reservation) ?? throw NotFound::reservation($reservation);

        if ($appointment->resource()->id !== $appointmentType->resourceId) {
            throw AppointmentRefused::otherType($appointmentType->id, $reservation);
        }

        return [$appointmentType, $appointment];
    }

    /**
     * @return array{BookableResource, DateTimeImmutable} the resource and the end of an appointment that may be asked of it
     */
    private function request(AppointmentType $type, DateTimeInterface $start, ?int $minutes): array
    {
        $length = $this->length($type, $minutes);
        $resource = $this->resource($type);
        $end = $this->end($start, $length * 60);
        $this->assertOffered($type, $resource, $start, $end, $type->step ?? $length);

        return [$resource, $end];
    }

    /**
     * Refuses a start `slots()` would not list for its step or a time away. The step counts from each midnight on the
     * resource's clock, and need not divide the day.
     */
    private function assertOffered(AppointmentType $type, BookableResource $resource, DateTimeInterface $start, DateTimeInterface $end, int $step): void
    {
        $interval = $this->interval($resource, $start, $end);

        if (0 !== ($interval->from - $interval->start->setTime(0, 0)->getTimestamp()) % (max(1, $step) * 60)) {
            throw AppointmentRefused::offStep($type->id, $step);
        }

        foreach ($this->away?->during($resource->id, $interval) ?? [] as $period) {
            if ($period->interval->overlaps($interval)) {
                throw AppointmentRefused::away($period);
            }
        }
    }

    private function resource(AppointmentType $type): BookableResource
    {
        $resource = $this->resources->get($type->resourceId);

        return $resource instanceof BookableResource && $resource->isActive() ? $resource : throw NotFound::resource($type->resourceId);
    }

    private function interval(BookableResource $resource, DateTimeInterface $start, DateTimeInterface $end): Interval
    {
        $zone = $resource->timezone();

        return new Interval(DateTimeImmutable::createFromInterface($start)->setTimezone($zone), DateTimeImmutable::createFromInterface($end)->setTimezone($zone));
    }

    private function length(AppointmentType $type, ?int $minutes): int
    {
        $minutes ??= $type->durations[0];

        if (!$type->offers($minutes)) {
            throw AppointmentRefused::lengthNotOffered($type->id, $minutes);
        }

        return $minutes;
    }

    private function end(DateTimeInterface $start, int $seconds): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($start)->add(new DateInterval(\sprintf('PT%dS', $seconds)));
    }

    private function charge(ChargeReason $reason, Reservation $appointment, ?Money $fee): ?Charge
    {
        if (!$fee instanceof Money) {
            return null;
        }

        $charge = new Charge($reason, $appointment->id, $appointment->holder(), $fee);
        $this->charges?->charge($charge);

        return $charge;
    }
}
