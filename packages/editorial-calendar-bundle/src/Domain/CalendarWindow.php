<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain;

use Phil\EditorialCalendar\EditorialCalendar;

/**
 * The part of the calendar between two moments.
 */
final readonly class CalendarWindow
{
    /**
     * @param array<string, int> $revisions the revision of each item, by identifier
     * @param bool               $truncated whether there was more than the bound
     */
    public function __construct(
        public EditorialCalendar $calendar,
        public array $revisions,
        public bool $truncated,
    ) {
    }
}
