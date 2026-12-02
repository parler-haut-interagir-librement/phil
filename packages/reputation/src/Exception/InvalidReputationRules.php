<?php

declare(strict_types=1);

namespace Phil\Reputation\Exception;

use InvalidArgumentException;

/**
 * The configuration of the rules is refused: their kinds of recognition, their points, their cap or their time zone.
 */
final class InvalidReputationRules extends InvalidArgumentException implements ReputationExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
