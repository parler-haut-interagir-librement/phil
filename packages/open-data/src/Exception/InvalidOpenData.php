<?php

declare(strict_types=1);

namespace Phil\OpenData\Exception;

use InvalidArgumentException;

/**
 * A dataset, a field, a cell or an address that breaks a rule of its form.
 */
final class InvalidOpenData extends InvalidArgumentException implements OpenDataException
{
    public static function because(string $reason): self
    {
        return new self(\sprintf('The open data is invalid: %s.', $reason));
    }
}
