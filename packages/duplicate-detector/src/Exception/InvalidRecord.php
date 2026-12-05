<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Exception;

use InvalidArgumentException;

/**
 * A record that cannot be compared: its identifier, a field name or a value.
 */
final class InvalidRecord extends InvalidArgumentException implements DuplicateDetectorExceptionInterface
{
    public static function because(string $why): self
    {
        return new self(ucfirst($why).'.');
    }
}
