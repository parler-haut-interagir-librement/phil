<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay;

use DateTimeZone;

/**
 * Reads the time zone a browser reports, from `Intl.DateTimeFormat().resolvedOptions().timeZone`, strictly.
 *
 * Only an IANA name written exactly as the tz database writes it is a zone: `DateTimeZone` would also take an offset
 * (`+05:00`), an abbreviation (`PST`) or another case (`america/toronto`), none of which a browser reports and the
 * first two of which say nothing of daylight saving time. The names the database keeps for compatibility
 * (`Asia/Calcutta`, `US/Eastern`) are zones: some browsers still report them.
 */
final class ReportedTimeZone
{
    public static function parse(?string $reported): ?DateTimeZone
    {
        return \in_array($reported, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) ? new DateTimeZone($reported) : null;
    }
}
