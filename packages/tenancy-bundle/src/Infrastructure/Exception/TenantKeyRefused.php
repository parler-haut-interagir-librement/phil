<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Exception;

use RuntimeException;

/**
 * A value of a tenant-scoped entity that would be encrypted under the key of no tenant, or of another tenant than its
 * own: destroying the keys of its tenant would then leave it readable. The encryption and the flush are refused.
 */
final class TenantKeyRefused extends RuntimeException
{
    public static function noActiveTenant(): self
    {
        return new self('A column encrypted under the key of its tenant is written while no tenant is active: enter the tenant of the entity first.');
    }

    public static function ofEntity(string $entity, ?string $tenant, ?string $active): self
    {
        return new self(\sprintf(
            'The entity "%s" belongs to %s and has columns encrypted under the key of its tenant, but %s: the flush is refused.',
            $entity,
            null === $tenant ? 'no tenant' : \sprintf('the tenant "%s"', $tenant),
            null === $active ? 'no tenant is active' : \sprintf('the tenant "%s" is active', $active),
        ));
    }
}
