<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application;

use Override;
use Phil\Availability\CalendarDays;
use Phil\Availability\Contract\AbsenceBook;
use Phil\Availability\ResourceAvailability;
use Phil\AvailabilityBundle\Domain\Repository\DateRepository;
use Phil\Reservation\Contract\Availability;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Application\Contract\ResourceHours;
use Phil\ReservationBundle\Domain\Model\BookableResource;

/**
 * The hours a resource really has: its usual ones, closed on its holidays, replaced on the days that have their own, less
 * its absences. `phil/reservation-bundle` asks for them at every check, booking and slot.
 */
final readonly class StoredResourceHours implements ResourceHours
{
    public function __construct(
        private AbsenceBook $absences,
        private DateRepository $dates,
        private HolidayCalendars $holidays,
    ) {
    }

    #[Override]
    public function of(BookableResource $resource, Availability $usual, Interval $period): ResourceAvailability
    {
        $zone = $resource->timezone();

        // A date typed by mistake, years away: nothing is open then, whatever is kept.
        if (!ResourceAvailability::covers($period)) {
            return new ResourceAvailability($usual, $zone);
        }

        // A window reaches past the period: what closes it there counts too, and so do the hours of the day before that
        // end after its midnight.
        $windows = $usual->windows($period);
        $span = Interval::ofTimestamps(
            min([$period->from, ...array_map(static fn (Interval $window): int => $window->from, $windows)]),
            max([$period->until, ...array_map(static fn (Interval $window): int => $window->until, $windows)]),
            $zone,
        );
        $first = CalendarDays::shift(CalendarDays::of($span->start, $zone), -2);
        $last = CalendarDays::shift(CalendarDays::of($span->end, $zone), 2);

        return new ResourceAvailability(
            $usual,
            $zone,
            $this->holidays->of($resource->id, $first, $last),
            $this->dates->exceptions($resource->id, $first, $last),
            $this->absences->during($resource->id, CalendarDays::interval($first, $last, $zone)),
        );
    }
}
