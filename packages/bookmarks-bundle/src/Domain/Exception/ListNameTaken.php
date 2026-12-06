<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain\Exception;

use RuntimeException;

/**
 * The member already has a list of that name, whatever its case.
 */
final class ListNameTaken extends RuntimeException implements BookmarksExceptionInterface
{
    public static function of(string $name): self
    {
        return new self(\sprintf('A list is already named "%s".', $name));
    }
}
