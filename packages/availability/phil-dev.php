<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // One adapter alone sees phil/calendar-import, which the application may not have.
        'layers' => [
            'PhilAvailability' => '^Phil\\\\Availability\\\\(?!Holidays\\\\CalendarImportHolidays$).*',
            'PhilAvailabilityCalendarImport' => '^Phil\\\\Availability\\\\Holidays\\\\CalendarImportHolidays$',
        ],
        'ruleset' => [
            'PhilAvailability' => ['DefaultAllowed', 'PhilAlmanac', 'PhilRecurrence', 'PhilReservation'],
            'PhilAvailabilityCalendarImport' => ['PhilAvailability', 'PhilCalendarImport', 'PhilRecurrence', 'DefaultAllowed'],
        ],
    ],
    'infection' => [
        'mutators' => [
            // A range starts at minute 0 at the earliest: the first is after -1 as it is after 0.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['\\$previous = 0;']],
            // `isset()` reads the key, whatever the value but null.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['\\$replaced\\[.*\\] = true;']],
            // The key and the day in the other order name one holiday just as well.
            'Concat' => ['ignoreSourceCodeByRegex' => ['\\$holidays\\[\\$event->key\\.\\$day\\] = .*']],
            // One occurrence past the most a calendar holds is enough to refuse it; two are as well.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*HolidayCalendar::MAX_HOLIDAYS \\+ 1\\);']],
            // The calendar built at the end refuses as many holidays: this stops before they fill the memory.
            'Throw_' => ['ignoreSourceCodeByRegex' => ['.*A calendar holds at most %d holidays\\..*']],
            // A cut that only touches the span takes nothing from it, compared or skipped.
            'LessThanOrEqualTo' => ['ignoreSourceCodeByRegex' => ['.*\\$end <= \\$from .*']],
            'GreaterThanOrEqualTo' => ['ignoreSourceCodeByRegex' => ['.*\\$start >= \\$until.*']],
        ],
    ],
    'docs' => ['translations' => 'blocking'],
];
