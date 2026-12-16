<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay\Exception;

use InvalidArgumentException;

/**
 * A time zone sent by a browser that is not an IANA zone name: the input of a visitor, never trusted.
 */
final class InvalidTimeZone extends InvalidArgumentException implements TimezoneDisplayException
{
    public static function notAZoneName(): self
    {
        return new self('The time zone sent is not an IANA time zone name, such as America/Toronto.');
    }
}
