<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A question of the stage, or a moderator's decision, that breaks a rule of the board.
 */
final class InvalidQuestion extends InvalidArgumentException implements LiveStreamException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
