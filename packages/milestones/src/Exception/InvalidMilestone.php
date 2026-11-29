<?php

declare(strict_types=1);

namespace Phil\Milestones\Exception;

use InvalidArgumentException;

/**
 * A value the library refuses: an identifier, a threshold, a counter value, a goal or a production threshold outside
 * its bounds or that does not hold together.
 */
final class InvalidMilestone extends InvalidArgumentException implements MilestonesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
