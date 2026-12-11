<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * A row of a matchmaking table holds a value the bundle never writes: edited by hand, or by another version. Its
 * message names the table and the column, never the value.
 */
final class StoredRowUnreadable extends RuntimeException implements MatchmakingException
{
    public static function column(string $table, string $column, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The column "%s" of a row of "%s" holds a value matchmaking does not write.', $column, $table), previous: $previous);
    }

    /**
     * Each value reads, but together they make nothing phil/listings accepts.
     */
    public static function row(string $table, Throwable $previous): self
    {
        return new self(\sprintf('A row of "%s" holds values matchmaking does not write.', $table), previous: $previous);
    }
}
