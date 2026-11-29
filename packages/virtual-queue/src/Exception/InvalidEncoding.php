<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Exception;

use Throwable;
use UnexpectedValueException;

/**
 * A stored line the codec refuses: not JSON, too large or too deep, a member missing, unknown or of the wrong kind, or
 * a policy or tickets the library would not build.
 */
final class InvalidEncoding extends UnexpectedValueException implements VirtualQueueExceptionInterface
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, 0, $previous);
    }
}
