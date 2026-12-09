<?php

declare(strict_types=1);

namespace Phil\ContactSync\Exception;

use Throwable;
use UnexpectedValueException;

/**
 * A vCard that cannot be read: too large, not UTF-8, not one card, or a line without a value.
 */
final class UnreadableVCard extends UnexpectedValueException implements ContactSyncException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self('The vCard cannot be read: '.$reason, previous: $previous);
    }
}
