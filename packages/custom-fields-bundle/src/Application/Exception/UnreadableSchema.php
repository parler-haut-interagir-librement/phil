<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Application\Exception;

use RuntimeException;
use Throwable;

/**
 * A stored schema that cannot be read: a missing file, a file too large, a definition the library refuses.
 */
final class UnreadableSchema extends RuntimeException implements CustomFieldsBundleExceptionInterface
{
    public static function because(string $name, string $reason, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The schema "%s" cannot be read: %s', $name, $reason), previous: $previous);
    }
}
