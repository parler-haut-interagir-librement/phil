<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Exception;

use LogicException;

/**
 * Work of the active tenant that Doctrine has not written yet and that a change of tenant would lose, or write under
 * the next one: an insertion waiting behind an entity about to be detached, or a changed collection of tenant-scoped
 * entities on an entity every tenant shares. The change is refused, and the unit of work stays in its tenant: flush, or
 * clear the entity manager, then enter the other tenant.
 */
final class UnwrittenTenantWork extends LogicException
{
    public static function insertion(string $entity): self
    {
        return new self(\sprintf('An entity "%s" waits to be inserted behind a tenant-scoped entity that the change of tenant detaches: flush the entity manager before entering another tenant.', $entity));
    }

    public static function collection(string $entity, string $field): self
    {
        return new self(\sprintf('The collection "%s::$%s" holds tenant-scoped entities and has changed since the last flush: flush the entity manager before entering another tenant.', $entity, $field));
    }
}
