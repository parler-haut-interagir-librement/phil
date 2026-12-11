<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Exception;

use RuntimeException;
use Throwable;

/**
 * A preview that could not be made, kept or read back: the converter failed, the store could not write, or a stored
 * preview is missing or damaged. The document's link still works; the page shows it alone.
 */
final class PreviewFailed extends RuntimeException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, previous: $previous);
    }
}
