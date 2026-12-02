<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Exception;

use InvalidArgumentException;

/**
 * The configuration of a ladder is refused: its levels, their requirements, its durations or its privileges.
 */
final class InvalidTrustLadder extends InvalidArgumentException implements TrustLevelsExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
