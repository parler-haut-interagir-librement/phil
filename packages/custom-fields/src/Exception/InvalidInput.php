<?php

declare(strict_types=1);

namespace Phil\CustomFields\Exception;

use InvalidArgumentException;

/**
 * A call the library refuses at run time: a key the field set does not have, a secret read as a plain value, the
 * record of a validation that failed, related records of an unknown relation or more of them than allowed.
 */
final class InvalidInput extends InvalidArgumentException implements CustomFieldsExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
