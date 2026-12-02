<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Exception;

use InvalidArgumentException;

/**
 * A value given to the library is refused: a member, a name, an activity, a reason or a level the ladder does not know.
 */
final class InvalidTrustLevel extends InvalidArgumentException implements TrustLevelsExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public static function unknownLevel(string $level): self
    {
        return new self(\sprintf('The ladder has no level "%s".', $level));
    }
}
