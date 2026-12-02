<?php

declare(strict_types=1);

namespace Phil\Spaces\Exception;

use RuntimeException;

/**
 * The space changed since it was read: read it again and retry.
 */
final class ConcurrentModification extends RuntimeException implements SpacesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
