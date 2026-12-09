<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A date the package cannot read: a text outside its notation, a month or a day that does not exist.
 */
final class InvalidDate extends InvalidArgumentException implements TimelineExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
