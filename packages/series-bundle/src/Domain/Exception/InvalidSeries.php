<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value given to the package breaks its rules: a member, a target, a title, a duration, a date, a place.
 */
final class InvalidSeries extends InvalidArgumentException implements SeriesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
