<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Storage;

use Phil\TenancyBundle\Domain\ValueObject\TenantId;

/**
 * The directory of a tenant in a storage scoped to the active tenant.
 *
 * A reference of at most {@see self::READABLE_LENGTH} lowercase letters, digits, hyphens and underscores stays
 * readable: `tenant.acme`. Any other reference becomes the hexadecimal SHA-256 of the reference: `tenant-` followed by
 * 64 characters. Uppercase letters are hashed because references are compared byte for byte while the file systems of
 * macOS and Windows fold case: `Acme` and `acme`, two tenants, would share a readable directory there. The two forms
 * never meet, one after a dot and the other after a hyphen, and neither holds a separator, a dot segment or a character
 * a file system or an object store refuses.
 */
final class TenantDirectory
{
    public const string PREFIX = 'tenant';

    public const int READABLE_LENGTH = 64;

    private const string READABLE = '/^[a-z0-9_-]{1,64}$/D';

    private function __construct()
    {
    }

    public static function of(TenantId $tenant): string
    {
        if (1 === preg_match(self::READABLE, $tenant->value)) {
            return self::PREFIX.'.'.$tenant->value;
        }

        return self::PREFIX.'-'.hash('sha256', $tenant->value);
    }
}
