<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\KeyManagement;

use Phil\TenancyBundle\Domain\ValueObject\TenantId;

/**
 * The scope of the data key of one tenant and one column: `tenant:`, the SHA-256 of the tenant reference in hexadecimal,
 * `:`, then the scope of the column.
 *
 * The tenant reference is hashed so that every scope of a tenant starts with a prefix of fixed length and of
 * hexadecimal digits only, which a `LIKE` reads without escaping and which no other tenant's prefix extends, and so
 * that the table of the data keys does not list the references of the tenants. The scope of a column that would not
 * fit in the 191 bytes of the store's column is replaced by `#` and its own SHA-256.
 */
final class TenantKeyScope
{
    public const string PREFIX = 'tenant:';

    /**
     * The length of the `scope` column of Symfony's DBAL data key store.
     */
    public const int MAX_LENGTH = 191;

    public static function of(TenantId $tenant, string $scope): string
    {
        $prefix = self::prefix($tenant);
        $scoped = $prefix.$scope;

        return \strlen($scoped) <= self::MAX_LENGTH ? $scoped : $prefix.'#'.hash('sha256', $scope);
    }

    /**
     * The start every scope of the tenant shares, and no scope of another tenant.
     */
    public static function prefix(TenantId $tenant): string
    {
        return self::PREFIX.hash('sha256', $tenant->value).':';
    }
}
