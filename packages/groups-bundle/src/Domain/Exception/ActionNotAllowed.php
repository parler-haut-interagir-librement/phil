<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Exception;

use RuntimeException;

/**
 * The person acting lacks the role, the permission or the level the action needs.
 */
final class ActionNotAllowed extends RuntimeException implements GroupsExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
