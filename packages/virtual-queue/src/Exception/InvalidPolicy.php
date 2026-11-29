<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Exception;

use InvalidArgumentException;

/**
 * A queue policy the library refuses to build: a setting outside its range.
 */
final class InvalidPolicy extends InvalidArgumentException implements VirtualQueueExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
