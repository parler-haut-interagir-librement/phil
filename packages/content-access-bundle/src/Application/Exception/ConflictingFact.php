<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Application\Exception;

use LogicException;

/**
 * Two sources gave the same fact for one decision: two providers, or a provider and the caller. A rule reads one value
 * per name, and which one wins is never left to the order of the services.
 */
final class ConflictingFact extends LogicException
{
    public static function named(string $name): self
    {
        return new self(\sprintf('The fact "%s" is given twice for one decision.', $name));
    }
}
