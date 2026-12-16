<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Exception;

use RuntimeException;

/**
 * No election has this identifier.
 */
final class ElectionNotFound extends RuntimeException implements ElectionsExceptionInterface
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('No election has the identifier "%s".', $id));
    }
}
