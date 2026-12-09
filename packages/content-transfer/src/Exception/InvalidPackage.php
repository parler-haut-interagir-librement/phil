<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Exception;

use RuntimeException;
use Throwable;

/**
 * A package read from JSON is not one the library takes: too large, not JSON, of another format or version, or with a
 * part out of its bounds. The message says which; the package came from another site and is never trusted.
 */
final class InvalidPackage extends RuntimeException implements ContentTransferExceptionInterface
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, 0, $previous);
    }
}
