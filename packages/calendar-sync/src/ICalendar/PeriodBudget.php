<?php

declare(strict_types=1);

namespace Phil\CalendarSync\ICalendar;

use Phil\CalendarSync\BusyPeriods;
use Phil\CalendarSync\Exception\InvalidCalendarData;

/**
 * How many busy periods one read of a calendar keeps, `BusyPeriods::MAX` at most, shared by every text of one answer as
 * `RuleBudget` is: a CalDAV multistatus may hold thousands of `calendar-data`.
 *
 * @internal
 */
final class PeriodBudget
{
    private int $spent = 0;

    /**
     * @throws InvalidCalendarData past `BusyPeriods::MAX` periods
     */
    public function spend(): void
    {
        if (++$this->spent > BusyPeriods::MAX) {
            throw InvalidCalendarData::because(\sprintf('A calendar gives %d busy periods in a window at most.', BusyPeriods::MAX));
        }
    }
}
