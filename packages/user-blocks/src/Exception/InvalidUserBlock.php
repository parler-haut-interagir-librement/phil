<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Exception;

use InvalidArgumentException;

/**
 * A value given to the library is refused: a member, a group, a domain, a keyword filter, a moment that is already past,
 * or a measure the target does not take.
 */
final class InvalidUserBlock extends InvalidArgumentException implements UserBlocksExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public static function unknownFilter(string $id): self
    {
        return new self(\sprintf('The member has no keyword filter "%s".', $id));
    }
}
