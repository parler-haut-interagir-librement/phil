<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\NaturalDates\Preference;
use Phil\NaturalDates\ReadingContext;

/**
 * The contexts of the tests: Thursday, November 12, 2026, 3:30 p.m., in Toronto, unless a test names another moment.
 */
final class Context
{
    public const string TIMEZONE = 'America/Toronto';

    public const string REFERENCE = '2026-11-12 15:30';

    public static function of(string $language = 'fr-CA', Preference $preference = Preference::Future, string $reference = self::REFERENCE): ReadingContext
    {
        $timezone = new DateTimeZone(self::TIMEZONE);

        return new ReadingContext(new DateTimeImmutable($reference, $timezone), $timezone, $language, $preference);
    }

    /**
     * A French question as the tests write it, with a plain space before its question mark: the reader sets a narrow
     * no-break space there.
     */
    public static function question(string $question): string
    {
        return str_replace(' ?', "\u{202F}?", $question);
    }
}
