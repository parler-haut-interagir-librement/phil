<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantEncryptedColumns;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantScopedEnvelopes;
use Phil\TenancyBundle\Tests\Benchmark\Fixture\Registry;
use Symfony\Component\KeyManagement\StoredEnvelopeEncrypter;
use Symfony\Component\KeyManagement\Test\InMemoryDataKeyStore;

/**
 * Every value written to an encrypted column goes through the decorator: the scope is looked up among the columns read
 * once from the mapping, then, for a column of a tenant, prefixed with the hash of the active tenant. Measured against
 * the store-backed encrypter alone, on a mapping without tenant columns.
 */
#[Groups('tenancy')]
final readonly class TenantScopedEnvelopesBench
{
    private StoredEnvelopeEncrypter $inner;

    private TenantScopedEnvelopes $envelopes;

    public function __construct()
    {
        $this->inner = new StoredEnvelopeEncrypter(new InMemoryDataKeyStore());
        $tenants = new TenantContext();
        $tenants->enter(TenantId::fromString('retail'));

        $this->envelopes = new TenantScopedEnvelopes($this->inner, $tenants, new TenantEncryptedColumns(new Registry()));
    }

    public function benchStoreAlone(): void
    {
        $this->inner->encrypt('customer.note', 'A note of a customer');
    }

    public function benchThroughTheDecorator(): void
    {
        $this->envelopes->encrypt('customer.note', 'A note of a customer');
    }
}
