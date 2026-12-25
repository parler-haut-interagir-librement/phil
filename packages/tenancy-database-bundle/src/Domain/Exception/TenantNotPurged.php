<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Domain\Exception;

use Phil\Ddd\Exception\DomainError;
use Phil\TenancyBundle\Domain\Placement\Placement;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use RuntimeException;

/**
 * The rows a tenant left in a former database, which were not deleted: nothing changed in either database.
 */
final class TenantNotPurged extends RuntimeException implements DomainError
{
    public static function livesElsewhere(TenantId $tenant, Placement $current, Placement $named): self
    {
        return new self(\sprintf('The tenant "%s" lives in "%s", not in "%s": nothing was deleted.', $tenant->value, $current->toString(), $named->toString()));
    }

    public static function livesThere(TenantId $tenant, Placement $current): self
    {
        return new self(\sprintf('The tenant "%s" lives in "%s": its rows there are not those of a former database.', $tenant->value, $current->toString()));
    }

    /**
     * @param array<string, int> $missing the rows whose key the current database does not have, by table
     */
    public static function missing(TenantId $tenant, Placement $former, Placement $current, array $missing): self
    {
        $tables = array_map(static fn (string $table, int $rows): string => \sprintf('%s: %d', $table, $rows), array_keys($missing), $missing);

        return new self(\sprintf('Rows of the tenant "%s" in "%s" are missing from "%s" (%s): nothing was deleted.', $tenant->value, $former->toString(), $current->toString(), implode(', ', $tables)));
    }
}
