<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Application\Exception;

use RuntimeException;

/**
 * A row of the version tables holds a value the bundle never writes.
 */
final class StoredVersionUnreadable extends RuntimeException implements EasyReadBundleExceptionInterface
{
    public static function column(string $table, string $column): self
    {
        return new self(\sprintf('The column "%s" of the table "%s" holds a value the bundle does not write.', $column, $table));
    }
}
