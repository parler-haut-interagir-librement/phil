<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Exception;

use RuntimeException;

/**
 * The action is refused: the member may not take it, a candidate would manage the election, or the election or the
 * candidacy is not in a phase that takes it.
 */
final class ActionNotAllowed extends RuntimeException implements ElectionsExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
