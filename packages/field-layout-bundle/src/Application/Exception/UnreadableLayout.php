<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Application\Exception;

use RuntimeException;
use Throwable;

/**
 * A stored layout that cannot be read: a missing file, a file too large, a text that is not YAML or JSON, a definition
 * the library refuses.
 */
final class UnreadableLayout extends RuntimeException implements FieldLayoutBundleExceptionInterface
{
    public static function because(string $name, string $reason, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The layout "%s" cannot be read: %s', $name, $reason), previous: $previous);
    }
}
