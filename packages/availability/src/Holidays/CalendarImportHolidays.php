<?php

declare(strict_types=1);

namespace Phil\Availability\Holidays;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\Availability\CalendarDays;
use Phil\Availability\Contract\HolidaySource;
use Phil\Availability\Exception\AvailabilityException;
use Phil\Availability\Exception\HolidaySourceFailed;
use Phil\CalendarImport\EventStatus;
use Phil\CalendarImport\Exception\InvalidSource;
use Phil\CalendarImport\Exception\SourceUnavailable;
use Phil\CalendarImport\Source\CalendarSource;
use Phil\CalendarImport\Source\EventSource;
use Phil\CalendarImport\SourceEvent;
use Phil\Recurrence\RecurrenceRule;

/**
 * Reads a feed of holidays with `phil/calendar-import`, whose `IcsUrlSource` reaches no private network and bounds the
 * time and the bytes of a read. Only whole-day events are holidays. A failure says its `FeedProblem`, never the address.
 */
final readonly class CalendarImportHolidays implements HolidaySource
{
    /**
     * @param DateTimeZone $timezone the clock of a calendar that names none (`X-WR-TIMEZONE`)
     */
    public function __construct(
        private EventSource $calendars,
        private DateTimeZone $timezone = new DateTimeZone('UTC'),
    ) {
    }

    #[Override]
    public function read(HolidayFeed $feed): array
    {
        try {
            $read = $this->calendars->fetch(CalendarSource::of($feed->id, $feed->address, $this->timezone))->result;
        } catch (InvalidSource) {
            throw HolidaySourceFailed::because(FeedProblem::Address->value);
        } catch (SourceUnavailable $failure) {
            throw HolidaySourceFailed::because($failure->kind->value);
        }

        $holidays = [];

        foreach ($read->events ?? [] as $event) {
            if (!$event->allDay) {
                continue;
            }

            try {
                $holidays[] = $this->holiday($event);
            } catch (AvailabilityException) {
                // An event without a name, or longer than a year, is no holiday: the others are kept.
            }
        }

        return $holidays;
    }

    /**
     * @throws AvailabilityException when the event cannot be a holiday
     */
    private function holiday(SourceEvent $event): HolidayEvent
    {
        $day = static fn (DateTimeImmutable $moment): string => self::day($moment, $event->timezone);
        $first = $day($event->start);
        // The end is excluded; some feeds write the day of the start.
        $last = max($first, CalendarDays::shift($day($event->end), -1));

        return new HolidayEvent(
            $event->uid,
            $event->title ?? '',
            $first,
            CalendarDays::count($first, $last),
            $event->rule instanceof RecurrenceRule ? $this->untilDay($event->rule, $event->timezone) : null,
            array_map($day, $event->additions),
            array_map($day, $event->exclusions),
            $event->recurrenceId instanceof DateTimeImmutable ? $day($event->recurrenceId) : null,
            EventStatus::Cancelled === $event->status,
        );
    }

    /**
     * RFC 5545 ends the rule of a whole-day event on a day; Outlook writes its midnight in UTC, which is the day before
     * east of Greenwich.
     */
    private function untilDay(RecurrenceRule $rule, DateTimeZone $timezone): RecurrenceRule
    {
        if (!$rule->until instanceof DateTimeImmutable || $rule->untilIsDate) {
            return $rule;
        }

        return RecurrenceRule::of(
            $rule->frequency,
            $rule->interval,
            null,
            CalendarDays::midnight(self::day($rule->until, $timezone), new DateTimeZone('UTC')),
            true,
            $rule->byDay,
            $rule->byMonthDay,
            $rule->byMonth,
            $rule->bySetPos,
            $rule->weekStart,
        );
    }

    /**
     * The day a moment stands for: the one it starts or ends on the clock of the event, else the one it is written with.
     */
    private static function day(DateTimeImmutable $moment, DateTimeZone $timezone): string
    {
        $local = $moment->setTimezone($timezone);

        return (\in_array($local->format('His'), ['000000', '235959'], true) ? $local : $moment)->format('Y-m-d');
    }
}
