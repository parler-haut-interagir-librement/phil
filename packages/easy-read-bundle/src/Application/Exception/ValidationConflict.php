<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Application\Exception;

use RuntimeException;
use Throwable;

/**
 * Another version of the same content item, level and locale was validated first, by a concurrent review: the table
 * holds one validated version per content item, level and locale. Reading the version again and reviewing it once more
 * supersedes the one validated meanwhile.
 */
final class ValidationConflict extends RuntimeException implements EasyReadBundleExceptionInterface
{
    public static function for(string $version, Throwable $previous): self
    {
        return new self(\sprintf('Another version of the content item was validated at the same level and locale while version "%s" was saved.', $version), previous: $previous);
    }
}
