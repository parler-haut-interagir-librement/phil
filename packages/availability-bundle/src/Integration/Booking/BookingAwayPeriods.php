<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Integration\Booking;

use Override;
use Phil\Availability\AbsenceReason;
use Phil\Availability\CalendarDays;
use Phil\Availability\Contract\AbsenceBook;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\PublicAbsence;
use Phil\Availability\ResourceAvailability;
use Phil\AvailabilityBundle\Application\AwayNotices;
use Phil\AvailabilityBundle\Application\HolidayCalendars;
use Phil\AvailabilityBundle\Domain\Repository\DateRepository;
use Phil\AvailabilityBundle\Infrastructure\Http\Pages;
use Phil\BookingBundle\Application\Contract\AwayPeriods;
use Phil\BookingBundle\Domain\ValueObject\AwayPeriod;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tells the pages of `phil/booking-bundle` when a resource is away, and why: the public note of an absence, with whom to
 * ask instead when that resource would take the same appointment, or the name of a holiday.
 */
final readonly class BookingAwayPeriods implements AwayPeriods
{
    public function __construct(
        private ResourceRepository $resources,
        private AbsenceBook $absences,
        private DateRepository $dates,
        private HolidayCalendars $holidays,
        private AwayNotices $notices,
        private TranslatorInterface $translator,
    ) {
    }

    #[Override]
    public function during(string $resourceId, Interval $period): array
    {
        $resource = $this->resources->get($resourceId);

        if (!$resource instanceof BookableResource || !ResourceAvailability::covers($period)) {
            return [];
        }

        $absences = $this->absences->during($resourceId, $period);
        $takenBy = [] === $absences ? null : $this->notices->for($resourceId, $period)?->takenByName;
        $away = [];

        foreach ($absences as $absence) {
            $away[] = new AwayPeriod($absence->interval, $this->note($absence->forVisitors(), $takenBy));
        }

        return [...$away, ...$this->closed($resource, $period)];
    }

    /**
     * A note is never cut: when the two do not fit together, the one that was written wins.
     */
    private function note(PublicAbsence $absence, ?string $takenBy): ?string
    {
        $parts = array_filter([
            $absence->note ?? ($absence->reason instanceof AbsenceReason ? $this->translator->trans('reason.'.$absence->reason->value, [], Pages::DOMAIN) : null),
            null === $takenBy ? null : $this->translator->trans('notice.taken_by', ['name' => $takenBy], Pages::DOMAIN),
        ], is_string(...));
        $note = implode(' ', $parts);

        return match (true) {
            '' === $note => null,
            mb_strlen($note) <= AwayPeriod::NOTE_LENGTH => $note,
            default => $parts[0] ?? null,
        };
    }

    /**
     * The days a holiday closes: those without hours of their own.
     *
     * @return list<AwayPeriod>
     */
    private function closed(BookableResource $resource, Interval $period): array
    {
        $zone = $resource->timezone();
        $first = CalendarDays::of($period->start, $zone);
        $last = CalendarDays::of($period->end, $zone);
        $own = array_column($this->dates->exceptions($resource->id, $first, $last), null, 'day');
        $closed = [];

        foreach ($this->holidays->of($resource->id, $first, $last)->between($first, $last) as $holiday) {
            for ($day = max($first, $holiday->firstDay); $day <= min($last, $holiday->lastDay()); $day = CalendarDays::shift($day, 1)) {
                if (isset($own[$day])) {
                    continue;
                }

                try {
                    $interval = CalendarDays::interval($day, $day, $zone);
                } catch (InvalidDay) {
                    // A day the clock skipped whole.
                    continue;
                }

                if ($interval->overlaps($period)) {
                    $closed[] = new AwayPeriod($interval, $holiday->name);
                }
            }
        }

        return $closed;
    }
}
