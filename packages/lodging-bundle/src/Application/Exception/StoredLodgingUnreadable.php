<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Application\Exception;

use Phil\LodgingBundle\Domain\Exception\LodgingException;
use RuntimeException;

/**
 * A row of the store the bundle cannot read back: written by something else, or damaged.
 */
final class StoredLodgingUnreadable extends RuntimeException implements LodgingException
{
    public static function column(string $table, string $column): self
    {
        return new self(\sprintf('Column "%s" of table "%s" holds a value the lodging bundle does not write.', $column, $table));
    }

    public static function row(string $table): self
    {
        return new self(\sprintf('A row of table "%s" holds values the lodging bundle does not write.', $table));
    }
}
