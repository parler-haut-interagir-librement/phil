<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain\Exception;

use RuntimeException;

/**
 * No timeline of that name is declared.
 */
final class TimelineNotFound extends RuntimeException implements TimelineExceptionInterface
{
    public static function named(string $name): self
    {
        return new self(\sprintf('No timeline is named "%s".', $name));
    }
}
