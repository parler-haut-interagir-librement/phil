<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain\Exception;

use RuntimeException;

/**
 * A number no text is sent to: in no numbering plan, or not a mobile number while the bundle requires one.
 */
final class NumberRefused extends RuntimeException implements SmsExceptionInterface
{
    public static function notValid(string $number): self
    {
        return new self(\sprintf('The number "%s" is in no numbering plan.', $number));
    }

    public static function notMobile(string $number): self
    {
        return new self(\sprintf('The number "%s" is not a mobile number.', $number));
    }
}
