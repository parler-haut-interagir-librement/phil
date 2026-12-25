<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Exception;

use LogicException;

/**
 * A tenant scope the filter cannot apply: a field it cannot turn into a single column, or an attribute on a
 * subclass of an inheritance hierarchy whose root does not carry it. This is a mapping error, raised rather
 * than ignored: an entity the filter skips would be visible across every tenant. It also names an encryption key
 * shared by a column of a tenant-scoped entity and a column of an entity every tenant shares, whose values would be
 * encrypted under a key of each tenant, and a tenant-scoped entity mapped to the second-level cache of Doctrine, which
 * no filter reaches.
 */
final class MisconfiguredTenantScope extends LogicException
{
    public static function forField(string $entity, string $field): self
    {
        return new self(\sprintf('The tenant-scoped entity "%s" names the field "%s", which is neither a mapped field nor a single-column association.', $entity, $field));
    }

    public static function sharedKey(string $key, string $scoped, string $shared): self
    {
        return new self(\sprintf('The encryption key "%s" is named by a column of the tenant-scoped entity "%s" and by a column of "%s", which is not tenant-scoped: give each of them a key of its own, since the first is encrypted under a key of each tenant.', $key, $scoped, $shared));
    }

    public static function onSubclass(string $root, string $subclass): self
    {
        return new self(\sprintf('The entity "%s" is tenant-scoped but its inheritance root "%s" is not: the filter reads the scope on the root, so it belongs there.', $subclass, $root));
    }

    public static function secondLevelCache(string $entity): self
    {
        return new self(\sprintf('The tenant-scoped entity "%s" is mapped to the second-level cache of Doctrine, whose keys do not name the tenant: `find()` would return the entity of another tenant. Remove its #[Cache] attribute, and that of the associations to it.', $entity));
    }
}
