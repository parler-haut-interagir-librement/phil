<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Exception;

use InvalidArgumentException;

/**
 * A call the library refuses: a ticket identifier it does not know or cannot accept, a number of seats below one, a
 * ticket whose times or state do not hold together, or a line restored from tickets that do not fit its policy.
 */
final class InvalidInput extends InvalidArgumentException implements VirtualQueueExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
