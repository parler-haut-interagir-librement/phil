<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay;

use DateTimeZone;
use Phil\TimezoneDisplay\Exception\InvalidTimeZone;

/**
 * Offers the browser's time zone to an account that has none, and never keeps it unless the visitor accepts.
 *
 * The server does not know the browser's zone: the page shows the offer, the browser fills in its zone, and only the
 * form the visitor sends to accept brings it back. A visitor who declines is not asked again.
 */
final class TimeZoneOffer
{
    public function shouldOffer(?DateTimeZone $account, bool $declined): bool
    {
        return !$account instanceof DateTimeZone && !$declined;
    }

    /**
     * @param string|null $reported the zone the browser filled in the form the visitor sent to accept
     *
     * @return DateTimeZone the zone for the application to save on the account
     *
     * @throws InvalidTimeZone when the form sent no IANA zone name
     */
    public function accept(?string $reported): DateTimeZone
    {
        return ReportedTimeZone::parse($reported) ?? throw InvalidTimeZone::notAZoneName();
    }
}
