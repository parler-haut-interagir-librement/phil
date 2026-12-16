<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Application\Exception;

use RuntimeException;
use Throwable;

/**
 * A row of the marks or the challenges holds what the bundle never writes: an unknown kind, a malformed identifier,
 * domain or instant. It was written by hand or by another program; the bundle refuses to guess what it meant.
 */
final class StoredMarkUnreadable extends RuntimeException implements VerificationMarksBundleExceptionInterface
{
    public static function row(string $table, string $id, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The row "%s" of %s is not one the bundle wrote.', $id, $table), previous: $previous);
    }
}
