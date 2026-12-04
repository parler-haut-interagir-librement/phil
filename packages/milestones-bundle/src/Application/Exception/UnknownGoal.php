<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Application\Exception;

use OutOfBoundsException;

/**
 * No goal of the catalogue bears the identifier asked for.
 */
final class UnknownGoal extends OutOfBoundsException implements MilestonesBundleExceptionInterface
{
    public static function named(string $goalId): self
    {
        return new self(\sprintf('No goal is named "%s".', substr($goalId, 0, 80)));
    }
}
