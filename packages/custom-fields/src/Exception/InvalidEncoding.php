<?php

declare(strict_types=1);

namespace Phil\CustomFields\Exception;

use Throwable;
use UnexpectedValueException;

/**
 * A stored field set or kit list that the codec refuses: not JSON, too large or too deep, of another version, with a
 * missing, unknown or invalid member.
 */
final class InvalidEncoding extends UnexpectedValueException implements CustomFieldsExceptionInterface
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, 0, $previous);
    }
}
