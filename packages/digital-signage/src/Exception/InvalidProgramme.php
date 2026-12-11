<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Exception;

use UnexpectedValueException;

/**
 * A frab schedule refused: not a schedule, or outside the bounds the reader keeps.
 */
final class InvalidProgramme extends UnexpectedValueException implements DigitalSignageException
{
    public static function because(string $reason): self
    {
        return new self('The schedule is refused: '.$reason);
    }
}
