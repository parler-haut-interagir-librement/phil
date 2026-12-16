<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Application\Exception;

use RuntimeException;
use Throwable;

/**
 * A row of the transfers table holds what the bundle never writes: an unknown status, a malformed identifier or
 * instant. It was written by hand or by another program; the bundle refuses to guess what it meant.
 */
final class StoredTransferUnreadable extends RuntimeException implements OwnershipTransferBundleExceptionInterface
{
    public static function row(string $id, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The stored transfer "%s" is not one the bundle wrote.', $id), 0, $previous);
    }
}
