<?php

declare(strict_types=1);

namespace Phil\Availability\Exception;

use RuntimeException;
use Throwable;

/**
 * A source that gave no holidays this time: the refresher keeps the last ones. Its message is kept in the state of the
 * feed: it never holds the address of the feed, which may carry a secret.
 */
final class HolidaySourceFailed extends RuntimeException implements AvailabilityException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, previous: $previous);
    }
}
