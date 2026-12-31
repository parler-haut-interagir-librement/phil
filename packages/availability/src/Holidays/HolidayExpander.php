<?php

declare(strict_types=1);

namespace Phil\Availability\Holidays;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Availability\CalendarDays;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Exception\InvalidHoliday;
use Phil\Recurrence\Recurrence;
use Phil\Recurrence\RecurrenceRule;

/**
 * Lays out the events of a feed as the holidays of a period: rules followed, dates added and taken away, occurrences
 * replaced or cancelled. Days are days of the calendar, on no clock.
 */
final readonly class HolidayExpander
{
    /** The most events laid out at once. */
    public const int MAX_EVENTS = 5000;

    /** The most occurrences counted from the start of their rules (`COUNT`), over all the events. */
    public const int MAX_COUNTED = 100_000;

    /**
     * The holidays that have a day from one to another, both included, by day.
     *
     * @param list<HolidayEvent> $events
     *
     * @return list<Holiday>
     *
     * @throws InvalidDay     when a bound is not a day
     * @throws InvalidHoliday when there are too many events or counted occurrences, or too many holidays in the
     *                        period
     */
    public function between(array $events, string $first, string $last): array
    {
        if (\count($events) > self::MAX_EVENTS) {
            throw InvalidHoliday::because(\sprintf('At most %d events are read at once.', self::MAX_EVENTS));
        }

        if (array_sum(array_map(static fn (HolidayEvent $event): int => $event->rule->count ?? 0, $events)) > self::MAX_COUNTED) {
            throw InvalidHoliday::because(\sprintf('The rules of a calendar count at most %d occurrences in all.', self::MAX_COUNTED));
        }

        CalendarDays::check($first);
        CalendarDays::check($last);
        // By the key of their event and their day, whose length is always the same.
        $replaced = [];

        foreach ($events as $event) {
            if (null !== $event->occurrence) {
                $replaced[$event->key.$event->occurrence] = true;
            }
        }

        $holidays = [];

        foreach ($events as $event) {
            if ($event->cancelled) {
                continue;
            }

            foreach ($this->days($event, $first, $last) as $day) {
                if (null === $event->occurrence && isset($replaced[$event->key.$day])) {
                    continue;
                }

                $holiday = $event->on($day);

                if ($day > $last || $holiday->lastDay() < $first) {
                    continue;
                }

                $holidays[$event->key.$day] = $holiday;

                if (\count($holidays) > HolidayCalendar::MAX_HOLIDAYS) {
                    throw InvalidHoliday::because(\sprintf('A calendar holds at most %d holidays.', HolidayCalendar::MAX_HOLIDAYS));
                }
            }
        }

        return new HolidayCalendar($holidays)->between($first, $last);
    }

    /**
     * The first days of an event: those that can touch the period when it follows a rule, all of them otherwise.
     *
     * @return array<string>
     */
    private function days(HolidayEvent $event, string $first, string $last): array
    {
        if (null !== $event->occurrence) {
            return [$event->firstDay];
        }

        if (!$event->rule instanceof RecurrenceRule) {
            return array_diff([$event->firstDay, ...$event->additions], $event->exclusions);
        }

        $occurrences = Recurrence::of(
            $this->moment($event->firstDay),
            $event->rule,
            array_map($this->moment(...), $event->exclusions),
            array_map($this->moment(...), $event->additions),
        )->between($this->moment($first)->modify(\sprintf('-%d days', $event->days)), $this->moment($last), HolidayCalendar::MAX_HOLIDAYS + 1);

        return array_map(static fn (DateTimeImmutable $occurrence): string => $occurrence->format('Y-m-d'), $occurrences);
    }

    private function moment(string $day): DateTimeImmutable
    {
        return CalendarDays::midnight($day, new DateTimeZone('UTC'));
    }
}
