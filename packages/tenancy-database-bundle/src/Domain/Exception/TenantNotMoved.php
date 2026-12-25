<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Domain\Exception;

use Phil\Ddd\Exception\DomainError;
use Phil\TenancyBundle\Domain\Placement\Placement;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use RuntimeException;
use Throwable;

/**
 * A move of a tenant from one database to another that did not happen: the rows copied to the target were removed,
 * and the tenant is still served from its source. A copy left in the target is named in the logs, and the next move
 * replaces it.
 */
final class TenantNotMoved extends RuntimeException implements DomainError
{
    public static function placementIsReadOnly(TenantId $tenant): self
    {
        return new self(\sprintf('The tenant "%s" cannot be moved: the TenantPlacement service does not implement PlacementStore.', $tenant->value));
    }

    public static function noLock(TenantId $tenant): self
    {
        return new self(\sprintf('The tenant "%s" cannot be moved: the server has none of the locks that keep two moves of a tenant apart, which MySQL, MariaDB and PostgreSQL have.', $tenant->value));
    }

    public static function alreadyMoving(TenantId $tenant): self
    {
        return new self(\sprintf('The tenant "%s" is being moved already, by another process.', $tenant->value));
    }

    public static function lockLost(TenantId $tenant, Placement $target): self
    {
        return new self(\sprintf('The tenant "%s" was not moved to "%s": the lock of the move was lost with its connection.', $tenant->value, $target->toString()));
    }

    public static function placementChanged(TenantId $tenant, Placement $target): self
    {
        return new self(\sprintf('The tenant "%s" was not moved to "%s": its placement changed while its rows were copied.', $tenant->value, $target->toString()));
    }

    public static function stopped(TenantId $tenant, Placement $target, int $signal): self
    {
        return new self(\sprintf('The tenant "%s" was not moved to "%s": the move was stopped by signal %d.', $tenant->value, $target->toString(), $signal));
    }

    public static function verificationFailed(TenantId $tenant, Placement $target, string $table): self
    {
        return new self(\sprintf('The tenant "%s" was not moved to "%s": the rows of %s in the target differ from those of the source.', $tenant->value, $target->toString(), $table));
    }

    public static function because(TenantId $tenant, Placement $target, Throwable $previous): self
    {
        return new self(\sprintf('The tenant "%s" was not moved to "%s": %s', $tenant->value, $target->toString(), $previous->getMessage()), 0, $previous);
    }
}
