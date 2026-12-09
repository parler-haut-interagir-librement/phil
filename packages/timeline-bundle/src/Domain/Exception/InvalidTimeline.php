<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value given to the package breaks its rules: a name, a title, an address, a place, an era, an entry.
 */
final class InvalidTimeline extends InvalidArgumentException implements TimelineExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
