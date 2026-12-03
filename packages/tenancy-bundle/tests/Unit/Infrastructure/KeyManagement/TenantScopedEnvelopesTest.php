<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement;

use Doctrine\Persistence\ManagerRegistry;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Exception\TenantKeyRefused;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantEncryptedColumns;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantKeyScope;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantScopedEnvelopes;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\EntityManagers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\KeyManagement\Envelope;
use Symfony\Component\KeyManagement\StoredDataKey;
use Symfony\Component\KeyManagement\StoredEnvelopeEncrypter;
use Symfony\Component\KeyManagement\Test\InMemoryDataKeyStore;

#[CoversClass(TenantScopedEnvelopes::class)]
#[CoversClass(TenantKeyRefused::class)]
final class TenantScopedEnvelopesTest extends TestCase
{
    private InMemoryDataKeyStore $store;

    private TenantContext $tenants;

    private TenantScopedEnvelopes $envelopes;

    protected function setUp(): void
    {
        $registry = self::createStub(ManagerRegistry::class);
        $registry->method('getManagers')->willReturn([EntityManagers::of([__DIR__.'/Fixture/Entity'])]);

        $this->store = new InMemoryDataKeyStore();
        $this->tenants = new TenantContext();
        $this->envelopes = new TenantScopedEnvelopes(new StoredEnvelopeEncrypter($this->store), $this->tenants, new TenantEncryptedColumns($registry));
    }

    public function testAValueOfATenantIsEncryptedUnderTheKeyOfItsTenantAndColumn(): void
    {
        $tenant = TenantId::fromString('retail');
        $envelope = $this->tenants->within($tenant, fn (): Envelope => $this->envelopes->encrypt('note.title', 'Hello', 'context'));

        self::assertSame([TenantKeyScope::of($tenant, 'note.title')], $this->scopes());
        self::assertSame('Hello', $this->envelopes->decrypt($envelope, 'context'));
    }

    public function testAValueEveryTenantSharesKeepsTheKeyOfItsColumn(): void
    {
        $envelope = $this->tenants->within(TenantId::fromString('retail'), fn (): Envelope => $this->envelopes->encrypt('shared.title', 'Hello'));

        self::assertSame(['shared.title'], $this->scopes());
        self::assertSame('Hello', $this->envelopes->decrypt($envelope));
    }

    public function testAValueEveryTenantSharesNeedsNoTenant(): void
    {
        $this->envelopes->encrypt('shared.title', 'Hello');

        self::assertSame(['shared.title'], $this->scopes());
    }

    public function testAValueOfATenantIsNeverEncryptedInNoTenant(): void
    {
        try {
            $this->envelopes->encrypt('note.title', 'Hello');
            self::fail('The encryption is refused.');
        } catch (TenantKeyRefused $tenantKeyRefused) {
            self::assertSame('A column encrypted under the key of its tenant is written while no tenant is active: enter the tenant of the entity first.', $tenantKeyRefused->getMessage());
        }

        self::assertSame([], $this->scopes(), 'No data key is created.');
    }

    public function testTwoTenantsEncryptUnderTwoKeys(): void
    {
        $this->tenants->within(TenantId::fromString('retail'), fn (): Envelope => $this->envelopes->encrypt('note.title', 'A'));
        $this->tenants->within(TenantId::fromString('wholesale'), fn (): Envelope => $this->envelopes->encrypt('note.title', 'B'));

        self::assertCount(2, array_unique($this->scopes()));
    }

    /**
     * @return list<string>
     */
    private function scopes(): array
    {
        return array_values(array_map(static fn (StoredDataKey $key): string => $key->scope, [...$this->store->all()]));
    }
}
