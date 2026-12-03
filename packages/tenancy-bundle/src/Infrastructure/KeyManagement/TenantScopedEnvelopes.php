<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\KeyManagement;

use Override;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Infrastructure\Exception\TenantKeyRefused;
use SensitiveParameter;
use Symfony\Component\KeyManagement\Envelope;
use Symfony\Component\KeyManagement\EnvelopeDecrypterInterface;
use Symfony\Component\KeyManagement\EnvelopeEncrypterInterface;

/**
 * Symfony's store-backed envelope encrypter, decorated: a value of an encrypted column of a tenant-scoped entity is
 * encrypted under a data key of the active tenant and of its column, {@see TenantKeyScope}, instead of a data key of
 * its column that every tenant shares. Destroying the data keys of a tenant, {@see TenantDataKeys}, then leaves its
 * values unreadable, and those of the other tenants readable.
 *
 * Such a value is never encrypted in no tenant: the encryption is refused. The other values, those of the entities
 * every tenant shares, keep the data key of their column. A value is decrypted with the data key its envelope refers to,
 * whatever tenant is active.
 */
final readonly class TenantScopedEnvelopes implements EnvelopeEncrypterInterface, EnvelopeDecrypterInterface
{
    public function __construct(
        private EnvelopeEncrypterInterface&EnvelopeDecrypterInterface $inner,
        private TenantContext $tenants,
        private TenantEncryptedColumns $columns,
    ) {
    }

    /**
     * @throws TenantKeyRefused when the scope is the one of a column of a tenant-scoped entity and no tenant is active
     */
    #[Override]
    public function encrypt(string $key, #[SensitiveParameter] string $plaintext, string $aad = ''): Envelope
    {
        if ($this->columns->covers($key)) {
            $key = TenantKeyScope::of($this->tenants->current() ?? throw TenantKeyRefused::noActiveTenant(), $key);
        }

        return $this->inner->encrypt($key, $plaintext, $aad);
    }

    #[Override]
    public function decrypt(Envelope $envelope, string $aad = ''): string
    {
        return $this->inner->decrypt($envelope, $aad);
    }
}
