<?php

declare(strict_types=1);

namespace Phil\Availability;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\Availability\Exception\InvalidDateException;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayCalendar;
use Phil\Availability\Internal\Spans;
use Phil\Reservation\Contract\Availability;
use Phil\Reservation\Interval;

/**
 * When a resource can be booked, in this order: its usual hours, closed on holidays, replaced on the days that have
 * hours of their own, less its absences. Given to a `Bookable`, it refuses what falls outside with
 * `ViolationCode::Unavailable`, and offers no slot there.
 */
final readonly class ResourceAvailability implements Availability
{
    /** The most days with hours of their own. */
    public const int MAX_EXCEPTIONS = 5000;

    /** Room is left on both sides of the days of `CalendarDays`: windows are read a few days past a period. */
    private const string FIRST = '1001-01-01';

    private const string LAST = '9997-12-31';

    /** @var array<string, DateException> by day */
    private array $exceptions;

    /**
     * @param Availability        $hours      the usual hours
     * @param DateTimeZone        $timezone   the clock of the holidays and of the days with hours of their own: the one
     *                                        of the usual hours
     * @param list<DateException> $exceptions
     * @param list<Absence>       $absences   those of this resource, over the period read at least
     *
     * @throws InvalidDateException when a day has hours of its own twice, or too many days have
     */
    public function __construct(
        private Availability $hours,
        private DateTimeZone $timezone,
        private HolidayCalendar $holidays = new HolidayCalendar(),
        array $exceptions = [],
        private array $absences = [],
    ) {
        $byDay = [];

        foreach ($exceptions as $exception) {
            if (isset($byDay[$exception->day])) {
                throw InvalidDateException::because(\sprintf('The day %s has hours of its own once.', $exception->day));
            }

            $byDay[$exception->day] = $exception;
        }

        if (\count($byDay) > self::MAX_EXCEPTIONS) {
            throw InvalidDateException::because(\sprintf('At most %d days have hours of their own.', self::MAX_EXCEPTIONS));
        }

        $this->exceptions = $byDay;
    }

    /**
     * Whether a period is in the years 1001 to 9997, those whose days are read: outside, nothing is open, and no holiday
     * is told.
     */
    public static function covers(Interval $period): bool
    {
        $utc = new DateTimeZone('UTC');

        return $period->from >= CalendarDays::midnight(self::FIRST, $utc)->getTimestamp()
            && $period->until <= CalendarDays::midnight(self::LAST, $utc)->getTimestamp();
    }

    #[Override]
    public function windows(Interval $period): array
    {
        if (!self::covers($period)) {
            return [];
        }

        $usual = array_map(static fn (Interval $window): array => [$window->from, $window->until], $this->hours->windows($period));
        $spans = [[$period->from, $period->until], ...$usual];
        // One day more on each side: the hours of the day before may end after its midnight, and those of the day after
        // touch it.
        $first = CalendarDays::shift($this->day(min(array_column($spans, 0))), -1);
        $last = CalendarDays::shift($this->day(max(array_column($spans, 1))), 1);

        $exceptions = array_filter($this->exceptions, static fn (DateException $exception): bool => $exception->day >= $first && $exception->day <= $last);
        $replaced = [];
        $own = [];

        foreach ($exceptions as $exception) {
            $replaced[] = $this->span($exception->day);
            $own = [...$own, ...$this->ranges($exception)];
        }

        $open = [...Spans::subtract($usual, [...$replaced, ...$this->closed($this->holidays->between($first, $last), $first, $last)]), ...$own];

        $away = array_map(static fn (Absence $absence): array => [$absence->interval->from, $absence->interval->until], $this->absences);
        $windows = [];

        foreach (Spans::subtract($open, $away) as [$from, $until]) {
            if ($from < $period->until && $period->from < $until) {
                $windows[] = Interval::ofTimestamps($from, $until, $this->timezone);
            }
        }

        return $windows;
    }

    /**
     * The holidays that close a day of a span, to tell why it cannot be booked.
     *
     * @return list<Holiday>
     */
    public function holidaysDuring(Interval $interval): array
    {
        if (!self::covers($interval)) {
            return [];
        }

        $first = $this->day($interval->from);
        $last = $this->day($interval->until - 1);

        return array_values(array_filter(
            $this->holidays->between($first, $last),
            fn (Holiday $holiday): bool => [] !== $this->closed([$holiday], $first, $last),
        ));
    }

    /**
     * The absences that overlap a span, as visitors read them.
     *
     * @return list<PublicAbsence>
     */
    public function absencesDuring(Interval $interval): array
    {
        return array_map(
            static fn (Absence $absence): PublicAbsence => $absence->forVisitors(),
            array_values(array_filter($this->absences, static fn (Absence $absence): bool => $absence->during($interval))),
        );
    }

    /**
     * The days from one to another the holidays close: those without hours of their own.
     *
     * @param list<Holiday> $holidays
     *
     * @return list<array{int, int}>
     */
    private function closed(array $holidays, string $first, string $last): array
    {
        $spans = [];

        foreach ($holidays as $holiday) {
            $end = min($holiday->lastDay(), $last);

            for ($day = max($holiday->firstDay, $first); $day <= $end; $day = CalendarDays::shift($day, 1)) {
                if (!isset($this->exceptions[$day])) {
                    $spans[] = $this->span($day);
                }
            }
        }

        return $spans;
    }

    /**
     * @return array{int, int}
     */
    private function span(string $day): array
    {
        return [
            CalendarDays::midnight($day, $this->timezone)->getTimestamp(),
            CalendarDays::midnight(CalendarDays::shift($day, 1), $this->timezone)->getTimestamp(),
        ];
    }

    /**
     * None on a day the clock skipped whole: its midnight is that of the next day, whose hours they are not.
     *
     * @return list<array{int, int}>
     */
    private function ranges(DateException $exception): array
    {
        $midnight = CalendarDays::midnight($exception->day, $this->timezone);

        if ($midnight->format('Y-m-d') !== $exception->day) {
            return [];
        }

        return array_map(static fn (array $range): array => [
            $midnight->setTime(0, $range[0])->getTimestamp(),
            $midnight->setTime(0, $range[1])->getTimestamp(),
        ], $exception->hours);
    }

    private function day(int $timestamp): string
    {
        return CalendarDays::of(new DateTimeImmutable('@'.$timestamp), $this->timezone);
    }
}
