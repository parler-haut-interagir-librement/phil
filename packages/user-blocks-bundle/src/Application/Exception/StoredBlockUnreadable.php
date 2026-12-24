<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Application\Exception;

use RuntimeException;
use Throwable;

/**
 * A row of the user-blocks tables holds a value the bundle never writes.
 */
final class StoredBlockUnreadable extends RuntimeException implements UserBlocksBundleExceptionInterface
{
    public static function column(string $table, string $column, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The column "%s" of the table "%s" holds a value the bundle does not write.', $column, $table), previous: $previous);
    }
}
