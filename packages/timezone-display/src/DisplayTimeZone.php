<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay;

use DateTimeZone;

/**
 * The time zone the server writes a time in, before the browser rewrites it in its own.
 *
 * The account's zone comes first, then the event's, then the site's. The browser's zone is never guessed on the
 * server, from an address or otherwise: the page rewrites the time where the browser knows it, and the account keeps
 * it only once the visitor accepts it, through `TimeZoneOffer`.
 */
final readonly class DisplayTimeZone
{
    public function __construct(
        private DateTimeZone $site,
    ) {
    }

    public function resolve(?DateTimeZone $account, ?DateTimeZone $event = null): DateTimeZone
    {
        return $account ?? $event ?? $this->site;
    }
}
