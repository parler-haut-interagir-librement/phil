<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Application\Exception;

use InvalidArgumentException;
use Phil\TimezoneDisplay\Attendance;

/**
 * A zone or an attendance a template names that the bundle does not know: a mistake of the application, never a
 * visitor's input, which the offer refuses on its own.
 */
final class InvalidTimeArgument extends InvalidArgumentException implements TimezoneDisplayBundleExceptionInterface
{
    public static function zone(string $zone): self
    {
        return new self(\sprintf('"%s" is not an IANA time zone name, such as America/Toronto, written as the tz database writes it.', $zone));
    }

    public static function attendance(string $attendance): self
    {
        return new self(\sprintf('"%s" is not an attendance; use "%s" or "%s".', $attendance, Attendance::InPerson->value, Attendance::Online->value));
    }
}
