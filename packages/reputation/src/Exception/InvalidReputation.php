<?php

declare(strict_types=1);

namespace Phil\Reputation\Exception;

use InvalidArgumentException;

/**
 * A value given to the library is refused: a member, a subject, a reason, a number of points or a kind of recognition
 * the rules do not know.
 */
final class InvalidReputation extends InvalidArgumentException implements ReputationExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public static function unknownKind(string $kind): self
    {
        return new self(\sprintf('The rules have no kind of recognition "%s".', $kind));
    }
}
