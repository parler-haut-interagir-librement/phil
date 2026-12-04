<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Application\Exception;

use InvalidArgumentException;

/**
 * A goal defined wrong: a goal that counts days without its start, a label of no milestone, a goal named twice.
 */
final class InvalidGoalDefinition extends InvalidArgumentException implements MilestonesBundleExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
