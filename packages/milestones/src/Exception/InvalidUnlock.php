<?php

declare(strict_types=1);

namespace Phil\Milestones\Exception;

use LogicException;
use Throwable;

/**
 * An unlock the library refuses: a milestone the goal does not hold, a change to a closed goal, or stored unlocks that
 * do not read back.
 */
final class InvalidUnlock extends LogicException implements MilestonesExceptionInterface
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, previous: $previous);
    }
}
