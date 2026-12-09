<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A text given to the package breaks its rules: not UTF-8, empty, longer than its bound, or more segments than allowed.
 */
final class InvalidSms extends InvalidArgumentException implements SmsExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
