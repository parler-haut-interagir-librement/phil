<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application\Exception;

use RuntimeException;

/**
 * A row of the ledger holds a value the bundle never writes.
 */
final class StoredEntryUnreadable extends RuntimeException implements ReputationBundleExceptionInterface
{
    public static function column(string $table, string $column): self
    {
        return new self(\sprintf('The column "%s" of the table "%s" holds a value the bundle does not write.', $column, $table));
    }
}
