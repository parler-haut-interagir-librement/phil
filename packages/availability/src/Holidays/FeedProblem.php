<?php

declare(strict_types=1);

namespace Phil\Availability\Holidays;

/**
 * Why a feed gave no holidays, for a page to say in its own words. `CalendarImportHolidays` gives one of these values as
 * the message of its `HolidaySourceFailed`, which `FeedState::$failure` keeps; any other text is `Other`.
 */
enum FeedProblem: string
{
    case Unreachable = 'unreachable';

    case Status = 'status';

    case Refused = 'refused';

    case TooLarge = 'too-large';

    case Invalid = 'invalid';

    case Address = 'address';

    /** No holiday in the period, or one that cannot be kept. */
    case Other = 'other';

    public static function of(string $failure): self
    {
        return self::tryFrom($failure) ?? self::Other;
    }
}
