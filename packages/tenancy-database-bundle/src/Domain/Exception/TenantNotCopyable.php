<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Domain\Exception;

use Phil\Ddd\Exception\DomainError;
use RuntimeException;

/**
 * A mapping whose rows a move cannot copy table by table: tables that reference each other, or a key of several
 * columns where a tenant's rows are found through one. Or tables outside the tenant whose rows reference its own, and
 * which deleting its rows would delete, change or leave behind.
 */
final class TenantNotCopyable extends RuntimeException implements DomainError
{
    /**
     * @param list<string> $tables
     */
    public static function cycle(array $tables): self
    {
        return new self(\sprintf('The tenant-scoped tables %s reference each other: a move cannot order their rows.', implode(', ', $tables)));
    }

    public static function compositeKey(string $table): self
    {
        return new self(\sprintf('The table %s reaches its tenant through a key of several columns: a move copies a table reached through one column only.', $table));
    }

    /**
     * @param list<string> $tables
     */
    public static function unreached(array $tables): self
    {
        return new self(\sprintf('The tables %s are not tenant-scoped, but their rows reference rows of the tenant: a move does not copy them, and emptying the source would lose them. Scope them to the tenant, or keep the source with --keep-source.', implode(', ', $tables)));
    }

    /**
     * @param list<string> $tables
     */
    public static function unreachedWhereRowsAreReplaced(array $tables): self
    {
        return new self(\sprintf('The tables %s are not tenant-scoped, but their rows reference rows of the tenant, and the database holds rows of the tenant already: deleting those would lose the rows that reference them. Scope the tables to the tenant, or remove these rows yourself.', implode(', ', $tables)));
    }
}
