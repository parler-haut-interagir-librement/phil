<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Application\Exception;

use DomainException;

/**
 * A count the goal cannot take: a goal that counts days reads its counter from the clock, and a counter stays between
 * 0 and its maximum.
 */
final class CounterRefused extends DomainException implements MilestonesBundleExceptionInterface
{
    public static function countsDays(string $goalId): self
    {
        return new self(\sprintf('The goal "%s" counts days: its counter comes from the clock, never from a count.', $goalId));
    }

    public static function outOfBounds(string $goalId, int $value, int $max): self
    {
        return new self(\sprintf('The counter of the goal "%s" stays from 0 to %d; %d is not.', $goalId, $max, $value));
    }

    public static function nothing(string $goalId): self
    {
        return new self(\sprintf('A count toward the goal "%s" adds or takes away at least 1.', $goalId));
    }
}
