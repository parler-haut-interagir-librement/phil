<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay;

use IntlDateFormatter;

/**
 * How much of a date or a time to write, named as `Intl.DateTimeFormat` names its `dateStyle` and `timeStyle`, so that
 * the browser rewrites a time with the length the server chose.
 */
enum FormatStyle: string
{
    case Full = 'full';
    case Long = 'long';
    case Medium = 'medium';
    case Short = 'short';
    case None = 'none';

    public function icu(): int
    {
        return match ($this) {
            self::Full => IntlDateFormatter::FULL,
            self::Long => IntlDateFormatter::LONG,
            self::Medium => IntlDateFormatter::MEDIUM,
            self::Short => IntlDateFormatter::SHORT,
            self::None => IntlDateFormatter::NONE,
        };
    }
}
