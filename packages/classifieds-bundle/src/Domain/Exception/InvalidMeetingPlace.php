<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Exception;

use LogicException;

/**
 * The configuration declares a public place the bundle cannot offer.
 */
final class InvalidMeetingPlace extends LogicException implements ClassifiedsException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
