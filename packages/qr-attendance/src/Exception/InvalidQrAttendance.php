<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Exception;

use InvalidArgumentException;

/**
 * A key, a credential to sign or a room code setting was given a value the library cannot work with.
 */
final class InvalidQrAttendance extends InvalidArgumentException implements QrAttendanceExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
