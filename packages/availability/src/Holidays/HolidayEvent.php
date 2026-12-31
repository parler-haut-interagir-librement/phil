<?php

declare(strict_types=1);

namespace Phil\Availability\Holidays;

use Phil\Availability\CalendarDays;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Exception\InvalidHoliday;
use Phil\Availability\Internal\Text;
use Phil\Recurrence\RecurrenceRule;

/**
 * A whole-day event of an iCalendar feed, as its source reads it: once, repeated by a rule, or the change of one
 * occurrence. `HolidayExpander` turns events into the holidays of a period.
 */
final readonly class HolidayEvent
{
    /** The most dates added to an event, and the most taken away. */
    public const int MAX_DATES = 1000;

    /** The key of its holidays: the UID, or its hash when it is too long or not one line of text. */
    public string $key;

    /** The name of its holidays: the `SUMMARY`, as one line cut to the longest name. */
    public string $name;

    /**
     * @param string          $uid        the `UID`
     * @param string          $name       the `SUMMARY`, which only a cancelled event may lack
     * @param string          $firstDay   the `DTSTART`, as `Y-m-d`
     * @param int             $days       the days up to `DTEND`, which is excluded
     * @param ?RecurrenceRule $rule       the `RRULE`
     * @param list<string>    $additions  the days of the `RDATE`
     * @param list<string>    $exclusions the days of the `EXDATE`
     * @param ?string         $occurrence the day of the `RECURRENCE-ID`: the occurrence of the event of the same UID this
     *                                    one replaces
     * @param bool            $cancelled  whether its `STATUS` is `CANCELLED`
     *
     * @throws InvalidDay     when a day is not one
     * @throws InvalidHoliday when the name is blank, or the number of days or the number of dates is out of bounds
     */
    public function __construct(
        public string $uid,
        string $name,
        public string $firstDay,
        public int $days = 1,
        public ?RecurrenceRule $rule = null,
        public array $additions = [],
        public array $exclusions = [],
        public ?string $occurrence = null,
        public bool $cancelled = false,
    ) {
        $this->key = Text::isId($uid) ? $uid : hash('sha256', $uid);

        $this->name = Text::line($name, Holiday::MAX_NAME_LENGTH);

        if (!$cancelled && '' === $this->name) {
            throw InvalidHoliday::because('A holiday has a name.');
        }

        if ($days < 1 || $days > Holiday::MAX_DAYS) {
            throw InvalidHoliday::because(\sprintf('A holiday lasts 1 to %d days, not %d.', Holiday::MAX_DAYS, $days));
        }

        if (\count($additions) > self::MAX_DATES || \count($exclusions) > self::MAX_DATES) {
            throw InvalidHoliday::because(\sprintf('A repeated holiday adds or takes away at most %d dates.', self::MAX_DATES));
        }

        foreach ([$firstDay, ...$additions, ...$exclusions, ...(null === $occurrence ? [] : [$occurrence])] as $day) {
            CalendarDays::check($day);
        }
    }

    /**
     * It on another of its days.
     *
     * @throws InvalidHoliday when it is cancelled and has no name
     */
    public function on(string $day): Holiday
    {
        return new Holiday($this->key, $this->name, $day, $this->days);
    }
}
