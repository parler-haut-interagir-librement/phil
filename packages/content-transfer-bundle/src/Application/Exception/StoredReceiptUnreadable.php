<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application\Exception;

use RuntimeException;
use Throwable;

/**
 * A row of the receipts table holds what the bundle never writes; the bundle refuses to guess what it meant.
 */
final class StoredReceiptUnreadable extends RuntimeException implements ContentTransferBundleExceptionInterface
{
    public static function row(string $id, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The stored receipt "%s" is not one the bundle wrote.', $id), previous: $previous);
    }
}
