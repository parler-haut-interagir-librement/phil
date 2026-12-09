<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Exception;

use InvalidArgumentException;

/**
 * A value out of its bounds: an identifier, an address, a domain, a statement or a reason. The message says which
 * bound, never the value.
 */
final class InvalidMark extends InvalidArgumentException implements VerificationMarksExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
