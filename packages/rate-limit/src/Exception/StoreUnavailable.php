<?php

declare(strict_types=1);

namespace Phil\RateLimit\Exception;

use RuntimeException;

/**
 * The cache pool of a rate limit did not keep what it was given: its server is unreachable, full or read-only. The
 * pool logged the cause itself; the message names neither the key nor the client.
 */
final class StoreUnavailable extends RuntimeException
{
    public static function notSaved(): self
    {
        return new self('The cache pool did not save the count of a rate limit.');
    }

    public static function notDeleted(): self
    {
        return new self('The cache pool did not delete the count of a rate limit.');
    }
}
