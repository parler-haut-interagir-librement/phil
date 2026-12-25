<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Doctrine\TenantSecondLevelCacheFactory;
use Phil\TenancyBundle\Infrastructure\Doctrine\TenantSecondLevelCachePass;
use Phil\TenancyBundle\Infrastructure\Exception\MisconfiguredTenantScope;
use Phil\TenancyBundle\Tests\Functional\SecondLevelCache\Entity\Currency;
use Phil\TenancyBundle\Tests\Functional\SecondLevelCache\Entity\Invoice;
use Phil\TenancyBundle\Tests\Functional\SecondLevelCache\SecondLevelCacheKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A second-level cache in a pool scoped to the tenant. Without the refusal, the invoice of wholesale read with the
 * filter suspended, for cross-tenant work done in retail, would then be found by `find()` in retail.
 */
#[CoversClass(TenantSecondLevelCacheFactory::class)]
#[CoversClass(TenantSecondLevelCachePass::class)]
#[CoversClass(MisconfiguredTenantScope::class)]
final class SecondLevelCacheTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return SecondLevelCacheKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        FunctionalTestCase::skipWithoutEventDispatcher();
        $manager = $this->manager('default');
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());
        $manager->getConnection()->insert('cached_currency', ['id' => 'CAD']);
        $manager->getConnection()->insert('cached_invoice', ['id' => 'W-1', 'tenantRef' => 'wholesale', 'currency_id' => 'CAD']);
        $context = self::getContainer()->get(TenantContext::class);
        self::assertInstanceOf(TenantContext::class, $context);
        $context->enter(TenantId::fromString('retail'));
    }

    #[TestWith(['default'])]
    #[TestWith(['reports'])]
    public function testATenantScopedEntityIsRefusedInTheCache(string $name): void
    {
        $manager = $this->manager($name);

        $this->expectException(MisconfiguredTenantScope::class);
        $this->expectExceptionMessageIsOrContains('The tenant-scoped entity "'.Invoice::class.'" is mapped to the second-level cache of Doctrine');

        $manager->getFilters()->suspend('phil_tenancy');
        $manager->find(Invoice::class, 'W-1');
        $manager->clear();
        $manager->getFilters()->restore('phil_tenancy');
        self::assertNull($manager->find(Invoice::class, 'W-1'));
    }

    public function testASharedEntityIsStillServedByTheCache(): void
    {
        $manager = $this->manager('default');
        self::assertInstanceOf(Currency::class, $manager->find(Currency::class, 'CAD'));
        $manager->clear();
        $manager->getConnection()->executeStatement('DELETE FROM cached_currency');

        self::assertInstanceOf(Currency::class, $manager->find(Currency::class, 'CAD'));
    }

    private function manager(string $name): EntityManagerInterface
    {
        $manager = self::getContainer()->get(\sprintf('doctrine.orm.%s_entity_manager', $name));
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }
}
