<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Exception;

use RuntimeException;
use Throwable;

/**
 * An archive that cannot be written or is not one the library reads: not a ZIP file, over its limits, of another format
 * or version, with a file missing, added or altered, or with parts that do not agree. The archive came from elsewhere
 * and is never trusted.
 */
final class InvalidArchive extends RuntimeException implements ContentArchiveExceptionInterface
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, 0, $previous);
    }
}
