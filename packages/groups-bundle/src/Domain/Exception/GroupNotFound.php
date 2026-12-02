<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Exception;

use DomainException;

/**
 * No group goes by that identifier or slug, or the person asking may not know that it exists: a secret group is not
 * found by whoever is neither a member nor invited.
 */
final class GroupNotFound extends DomainException implements GroupsExceptionInterface
{
    public static function named(string $group): self
    {
        return new self(\sprintf('No group "%s" was found.', $group));
    }
}
