<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay;

/**
 * A time written in one zone for one locale, in parts the application's template places and words itself:
 * "7:00 PM EST in Toronto".
 */
final readonly class FormattedTime
{
    /**
     * @param string      $text         the date and the time, without the zone
     * @param string      $zone         the IANA name of the zone the time is written in
     * @param string      $abbreviation the locale's short name of the zone at that instant, such as `EST` or `UTC+1`
     * @param string|null $city         the locale's name of the zone's city, such as `Toronto`; none for `UTC` and `Etc/…`
     */
    public function __construct(
        public string $text,
        public string $zone,
        public string $abbreviation,
        public ?string $city,
    ) {
    }
}
