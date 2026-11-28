<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition\Exception;

use InvalidArgumentException;

/**
 * A value that the library never accepts: an empty card identifier, a stability out of its bounds, parameters an
 * optimiser could not have produced, more cards or reviews in one call than allowed.
 */
final class InvalidInput extends InvalidArgumentException implements SpacedRepetitionExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
