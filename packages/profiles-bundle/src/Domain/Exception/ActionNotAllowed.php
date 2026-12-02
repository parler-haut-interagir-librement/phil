<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Exception;

use RuntimeException;

/**
 * The viewer may not do what they asked: read the history of names without being a moderator.
 */
final class ActionNotAllowed extends RuntimeException implements ProfilesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
