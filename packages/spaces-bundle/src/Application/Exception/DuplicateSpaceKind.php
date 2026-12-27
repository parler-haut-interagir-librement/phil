<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Application\Exception;

use LogicException;

/**
 * Two services of the application describe the same kind of space.
 */
final class DuplicateSpaceKind extends LogicException
{
    public static function named(string $kind): self
    {
        return new self(\sprintf('Two services describe the kind of space "%s": keep one.', $kind));
    }
}
