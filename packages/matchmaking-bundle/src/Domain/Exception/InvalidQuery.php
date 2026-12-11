<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Exception;

use InvalidArgumentException;

final class InvalidQuery extends InvalidArgumentException implements MatchmakingException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
