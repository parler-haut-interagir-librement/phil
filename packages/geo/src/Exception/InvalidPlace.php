<?php

declare(strict_types=1);

namespace Phil\Geo\Exception;

use InvalidArgumentException;

/**
 * A place that cannot be described as given.
 */
final class InvalidPlace extends InvalidArgumentException implements GeoException
{
    public static function country(string $code): self
    {
        return new self(\sprintf('A country is its two letters of ISO 3166-1; "%s" is not.', $code));
    }

    public static function timeouts(float $timeout, float $maxDuration): self
    {
        return new self(\sprintf('The timeouts of a provider are above zero and at most 120 seconds, the whole call no shorter than the wait; %s and %s are not.', $timeout, $maxDuration));
    }

    /**
     * The refused value comes from the client and is most often an IP address, which is personal data: the message
     * leaves it out, so that a log line holds no address and cannot be forged nor bloated.
     */
    public static function ip(): self
    {
        return new self('The text is not an IP address.');
    }
}
