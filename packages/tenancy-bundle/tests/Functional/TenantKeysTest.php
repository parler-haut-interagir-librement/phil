<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Console\DestroyTenantKeysCommand;
use Phil\TenancyBundle\Infrastructure\Exception\TenantKeyRefused;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantDataKeys;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantEncryptedColumns;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantKeyGuard;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantKeyScope;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantKeysPass;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantScopedEnvelopes;
use Phil\TenancyBundle\Tests\Functional\TenantKeys\Entity\Customer;
use Phil\TenancyBundle\Tests\Functional\TenantKeys\Entity\Supplier;
use Phil\TenancyBundle\Tests\Functional\TenantKeys\TenantKeysKernel;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Cache\Fixture\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\KeyManagement\Exception\DataKeyNotFoundException;

/**
 * The data keys of each tenant, in an application with Symfony's KeyManagement and its data key store: the encrypted
 * columns of a tenant-scoped entity get a data key of their tenant and of their column, and destroying the keys of a
 * tenant leaves its values unreadable while the other tenants, and the entities every tenant shares, still read theirs.
 */
#[CoversClass(TenantKeysPass::class)]
#[CoversClass(TenantScopedEnvelopes::class)]
#[CoversClass(TenantEncryptedColumns::class)]
#[CoversClass(TenantKeyGuard::class)]
#[CoversClass(TenantDataKeys::class)]
#[CoversClass(DestroyTenantKeysCommand::class)]
final class TenantKeysTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TenantKeysKernel::class;
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        /** @var array<string, mixed> $configuration */
        $configuration = $options['configuration'] ?? [];

        $directory = $options['directory'] ?? null;

        return new TenantKeysKernel('test', false !== ($options['debug'] ?? true), $configuration, \is_string($directory) ? $directory : null, true === ($options['profiler'] ?? false));
    }

    private TemporaryDirectory $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
        FunctionalTestCase::skipWithoutEventDispatcher();
        self::bootKernel();
        $manager = $this->manager();
        $metadata = $manager->getMetadataFactory()->getAllMetadata();
        $tool = new SchemaTool($manager);
        $tool->dropSchema($metadata);
        $this->connection()->executeStatement('DROP TABLE IF EXISTS key_management_data_keys');
        $tool->createSchema($metadata);

        $this->within('retail', static function (EntityManagerInterface $manager): void {
            $manager->persist(new Customer('retail', '555-0101', 'Prefers mornings'));
            $manager->flush();
        });
        $this->within('wholesale', static function (EntityManagerInterface $manager): void {
            $manager->persist(new Customer('wholesale', '555-0202', 'Pays by cheque'));
            $manager->flush();
        });
        $manager->persist(new Supplier('Paper & Co'));
        $manager->flush();
        $manager->clear();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->directory->remove();
    }

    public function testEachTenantHasDataKeysOfItsOwnForEachColumn(): void
    {
        $scopes = array_values(array_filter($this->connection()->fetchFirstColumn('SELECT scope FROM key_management_data_keys ORDER BY scope'), is_string(...)));

        $retail = TenantKeyScope::prefix(TenantId::fromString('retail'));
        $wholesale = TenantKeyScope::prefix(TenantId::fromString('wholesale'));

        self::assertCount(5, $scopes, 'Two columns of two tenants, and the column every tenant shares.');
        self::assertContains($retail.'customer.note', $scopes);
        self::assertContains($wholesale.'customer.note', $scopes);
        self::assertCount(2, array_filter($scopes, static fn (string $scope): bool => str_starts_with($scope, $retail)));
        self::assertCount(2, array_filter($scopes, static fn (string $scope): bool => str_starts_with($scope, $wholesale)));
        self::assertCount(1, array_filter($scopes, static fn (string $scope): bool => !str_starts_with($scope, TenantKeyScope::PREFIX)), 'The shared entity keeps the data key of its column.');
    }

    public function testEachTenantReadsItsOwnValues(): void
    {
        self::assertSame(['555-0101', 'Prefers mornings'], $this->customer('retail'));
        self::assertSame(['555-0202', 'Pays by cheque'], $this->customer('wholesale'));
    }

    public function testEachTenantReadsItsOwnValuesUnderTheProfiler(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['profiler' => true]);

        self::assertTrue(self::getContainer()->has('profiler'));
        self::assertSame(['555-0101', 'Prefers mornings'], $this->customer('retail'));
        self::assertSame(['555-0202', 'Pays by cheque'], $this->customer('wholesale'));
        self::assertSame(2, $this->service(TenantDataKeys::class)->destroy(TenantId::fromString('retail')));
    }

    public function testADestroyedTenantKeyLeavesItsRowsUnreadableWhileTheOtherTenantsReadTheirs(): void
    {
        $destroyed = $this->service(TenantDataKeys::class)->destroy(TenantId::fromString('retail'));

        self::assertSame(2, $destroyed);
        self::assertSame(['555-0202', 'Pays by cheque'], $this->customer('wholesale'));
        self::assertSame('Paper & Co', $this->supplier());

        $this->expectException(DataKeyNotFoundException::class);
        $this->customer('retail');
    }

    public function testADestroyedTenantKeyStaysDestroyedForAnotherProcess(): void
    {
        $this->service(TenantDataKeys::class)->destroy(TenantId::fromString('retail'));
        self::ensureKernelShutdown();
        self::bootKernel();

        self::assertSame(['555-0202', 'Pays by cheque'], $this->customer('wholesale'));

        $this->expectException(DataKeyNotFoundException::class);
        $this->customer('retail');
    }

    /**
     * Out of debug mode, the encrypted columns come from the cache in the second kernel, a second process here, which
     * serves the two tenants one after the other: each still writes under its own keys.
     */
    public function testTheColumnsKeptInTheCacheGiveEachTenantItsOwnKeys(): void
    {
        foreach (['first', 'second'] as $process) {
            self::ensureKernelShutdown();
            self::bootKernel(['debug' => false, 'directory' => $this->directory->path]);

            foreach (['retail', 'wholesale'] as $tenant) {
                $this->within($tenant, static function (EntityManagerInterface $manager) use ($tenant, $process): void {
                    $customers = $manager->getRepository(Customer::class)->findAll();
                    self::assertCount(1, $customers);
                    $customers[0]->note = $process.' note of '.$tenant;
                    $manager->flush();
                });
            }
        }

        $cache = self::getContainer()->get('cache.system');
        self::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $build = self::getContainer()->getParameter('container.build_id');
        self::assertIsString($build);
        self::assertTrue($cache->hasItem('phil_tenancy.encrypted_columns.'.$build));

        self::assertSame(2, $this->service(TenantDataKeys::class)->destroy(TenantId::fromString('retail')));
        self::assertSame(['555-0202', 'second note of wholesale'], $this->customer('wholesale'));

        $this->expectException(DataKeyNotFoundException::class);
        $this->customer('retail');
    }

    public function testTheStoreOfTheProcessForgetsTheKeysItHeld(): void
    {
        // Read once, so that the store of this process holds the key of the tenant.
        self::assertSame(['555-0101', 'Prefers mornings'], $this->customer('retail'));

        $this->service(TenantDataKeys::class)->destroy(TenantId::fromString('retail'));

        $this->expectException(DataKeyNotFoundException::class);
        $this->customer('retail');
    }

    public function testATenantWritesUnderANewKeyAfterItsKeysWereDestroyed(): void
    {
        $this->service(TenantDataKeys::class)->destroy(TenantId::fromString('retail'));

        $this->within('retail', static function (EntityManagerInterface $manager): void {
            $manager->persist(new Customer('retail', '555-0303'));
            $manager->flush();
        });

        self::assertEquals(1, $this->connection()->fetchOne('SELECT COUNT(*) FROM key_management_data_keys WHERE scope LIKE ?', [TenantKeyScope::prefix(TenantId::fromString('retail')).'%']));
    }

    public function testAValueOfATenantIsNeverEncryptedInNoTenant(): void
    {
        $manager = $this->manager();
        $manager->persist(new Customer('retail', '555-0404'));

        $this->expectException(TenantKeyRefused::class);
        $this->expectExceptionMessageIsOrContains('belongs to the tenant "retail" and has columns encrypted under the key of its tenant, but no tenant is active');
        $manager->flush();
    }

    public function testAValueOfATenantIsNeverEncryptedUnderTheKeyOfAnother(): void
    {
        $this->expectException(TenantKeyRefused::class);
        $this->expectExceptionMessageIsOrContains('belongs to the tenant "retail" and has columns encrypted under the key of its tenant, but the tenant "wholesale" is active');

        $this->within('wholesale', static function (EntityManagerInterface $manager): void {
            // Work across tenants disables the filter, and with it the guard of the writes; the key stays the tenant's.
            $manager->getFilters()->disable('phil_tenancy');
            $manager->persist(new Customer('retail', '555-0505'));
            $manager->flush();
        });
    }

    public function testANullValueNeedsNoTenantKey(): void
    {
        $manager = $this->manager();
        $manager->clear();
        // In no tenant, the filter would hide every customer: the work spans the tenants.
        $manager->getFilters()->disable('phil_tenancy');
        $customer = $manager->getRepository(Customer::class)->findOneBy(['tenantRef' => 'retail']);
        self::assertInstanceOf(Customer::class, $customer);
        $customer->note = null;
        $manager->flush();
        $manager->getFilters()->enable('phil_tenancy');

        self::assertNull($this->connection()->fetchOne('SELECT note FROM customer WHERE tenant_ref = ?', ['retail']));
    }

    public function testAnUpdateOfAnotherColumnNeedsNoTenantKey(): void
    {
        $manager = $this->manager();
        $manager->clear();
        $manager->getFilters()->disable('phil_tenancy');
        $customer = $manager->getRepository(Customer::class)->findOneBy(['tenantRef' => 'retail']);
        self::assertInstanceOf(Customer::class, $customer);
        $customer->city = 'Montréal';
        $manager->flush();
        $manager->getFilters()->enable('phil_tenancy');

        self::assertSame('Montréal', $this->connection()->fetchOne('SELECT city FROM customer WHERE tenant_ref = ?', ['retail']));
        self::assertSame(['555-0101', 'Prefers mornings'], $this->customer('retail'));
    }

    public function testTheEncrypterRefusesAValueOfATenantInNoTenant(): void
    {
        $columns = $this->service(TenantEncryptedColumns::class);
        self::assertTrue($columns->covers('customer.note'));

        $this->expectException(TenantKeyRefused::class);
        $this->expectExceptionMessageIsOrContains('no tenant is active');
        $this->connection()->convertToDatabaseValue('A note', $this->manager()->getClassMetadata(Customer::class)->getTypeOfField('note') ?? 'string');
    }

    public function testTheCommandDestroysTheKeysOfATenantOnceConfirmed(): void
    {
        $tester = $this->application();

        self::assertSame(0, $tester->run(['command' => 'phil:tenancy:keys:destroy', 'reference' => 'retail', '--force' => true]));
        self::assertStringContainsString('2 data key(s) of the tenant "retail" destroyed.', $tester->getDisplay(true));
        self::assertSame(['555-0202', 'Pays by cheque'], $this->customer('wholesale'));
    }

    public function testTheCommandDestroysNothingWithoutConfirmation(): void
    {
        $tester = $this->application();
        $tester->setInputs(['no']);

        self::assertSame(1, $tester->run(['command' => 'phil:tenancy:keys:destroy', 'reference' => 'retail'], ['interactive' => true]));
        self::assertStringContainsString('Nothing was destroyed.', $tester->getDisplay(true));
        self::assertSame(['555-0101', 'Prefers mornings'], $this->customer('retail'));
    }

    public function testTheCommandDestroysNothingWhenItCannotAsk(): void
    {
        $tester = $this->application();

        self::assertSame(1, $tester->run(['command' => 'phil:tenancy:keys:destroy', 'reference' => 'retail'], ['interactive' => false]));
        self::assertSame(['555-0101', 'Prefers mornings'], $this->customer('retail'));
    }

    public function testTheCommandDestroysOnceConfirmed(): void
    {
        $tester = $this->application();
        $tester->setInputs(['yes']);

        self::assertSame(0, $tester->run(['command' => 'phil:tenancy:keys:destroy', 'reference' => 'retail'], ['interactive' => true]));

        $this->expectException(DataKeyNotFoundException::class);
        $this->customer('retail');
    }

    public function testDisabledTheColumnsOfEveryTenantShareTheKeyOfTheirColumn(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['configuration' => ['tenant_keys' => false]]);

        self::assertFalse(self::getContainer()->has(TenantDataKeys::class));
        self::assertFalse(self::getContainer()->has(TenantEncryptedColumns::class));
    }

    /**
     * The phone and the note of the customer of a tenant, read in that tenant from a cleared entity manager.
     *
     * @return array{string, ?string}
     */
    private function customer(string $tenant): array
    {
        return $this->within($tenant, static function (EntityManagerInterface $manager): array {
            $customers = $manager->getRepository(Customer::class)->findAll();
            self::assertCount(1, $customers);

            return [$customers[0]->phone, $customers[0]->note];
        });
    }

    private function supplier(): string
    {
        $manager = $this->manager();
        $manager->clear();

        $supplier = $manager->getRepository(Supplier::class)->findOneBy([]);
        self::assertInstanceOf(Supplier::class, $supplier);

        return $supplier->contact;
    }

    /**
     * @template T
     *
     * @param callable(EntityManagerInterface): T $work
     *
     * @return T
     */
    private function within(string $tenant, callable $work): mixed
    {
        $manager = $this->manager();
        $manager->clear();

        return $this->service(TenantContext::class)->within(TenantId::fromString($tenant), static fn (): mixed => $work($manager));
    }

    private function application(): ApplicationTester
    {
        $kernel = self::$kernel;
        self::assertInstanceOf(KernelInterface::class, $kernel);
        $application = new Application($kernel);
        $application->setAutoExit(false);

        return new ApplicationTester($application);
    }

    private function manager(): EntityManagerInterface
    {
        $manager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
