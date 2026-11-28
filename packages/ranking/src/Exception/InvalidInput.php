<?php

declare(strict_types=1);

namespace Phil\Ranking\Exception;

use InvalidArgumentException;

/**
 * A value that the library never accepts: an empty identifier, a negative vote count, a policy out of its bounds, more
 * entries than the policy allows in one call.
 */
final class InvalidInput extends InvalidArgumentException implements RankingException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
