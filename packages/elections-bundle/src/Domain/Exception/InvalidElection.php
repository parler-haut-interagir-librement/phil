<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value given to an election breaks its rules: a title too short, a schedule out of order, too many questions.
 */
final class InvalidElection extends InvalidArgumentException implements ElectionsExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
