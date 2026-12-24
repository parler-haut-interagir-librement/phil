<?php

declare(strict_types=1);

namespace Phil\GeoBundle\Infrastructure\MaxMind;

use RuntimeException;
use Throwable;

/**
 * A MaxMind database that could not be updated: the database in place is kept as it was, unless the message says the
 * new one took its place.
 */
final class UpdateFailed extends RuntimeException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The MaxMind database was not updated: %s', $reason), previous: $previous);
    }

    /**
     * A failure once the new database is in place.
     */
    public static function afterwards(string $reason): self
    {
        return new self(\sprintf('The MaxMind database was updated, but %s', $reason));
    }
}
