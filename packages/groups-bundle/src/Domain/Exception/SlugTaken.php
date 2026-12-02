<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Exception;

use DomainException;

/**
 * Another group already goes by that slug.
 */
final class SlugTaken extends DomainException implements GroupsExceptionInterface
{
    public static function of(string $slug): self
    {
        return new self(\sprintf('Another group already goes by the slug "%s".', $slug));
    }
}
