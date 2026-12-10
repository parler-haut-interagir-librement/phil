<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain\Exception;

use Throwable;
use UnexpectedValueException;

/**
 * A record kept by a store no longer reads as a change of consent. It is never skipped: a withdrawal left out would
 * let the next text through.
 */
final class UnreadableConsentRecord extends UnexpectedValueException implements SmsExceptionInterface
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, previous: $previous);
    }
}
