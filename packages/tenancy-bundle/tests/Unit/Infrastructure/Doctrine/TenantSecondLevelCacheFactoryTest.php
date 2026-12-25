<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Cache;
use Doctrine\ORM\Cache\CacheFactory;
use Doctrine\ORM\Cache\CollectionHydrator;
use Doctrine\ORM\Cache\EntityHydrator;
use Doctrine\ORM\Cache\Persister\Collection\CachedCollectionPersister;
use Doctrine\ORM\Cache\Persister\Entity\CachedEntityPersister;
use Doctrine\ORM\Cache\QueryCache;
use Doctrine\ORM\Cache\Region;
use Doctrine\ORM\Cache\TimestampRegion;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Persisters\Collection\CollectionPersister;
use Doctrine\ORM\Persisters\Entity\EntityPersister;
use Phil\TenancyBundle\Infrastructure\Doctrine\TenantSecondLevelCacheFactory;
use Phil\TenancyBundle\Infrastructure\Doctrine\TenantSecondLevelCachePass;
use Phil\TenancyBundle\Infrastructure\Exception\MisconfiguredTenantScope;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Switching\Gift;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Switching\Member;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Switching\Purchase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(TenantSecondLevelCacheFactory::class)]
#[CoversClass(TenantSecondLevelCachePass::class)]
#[CoversClass(MisconfiguredTenantScope::class)]
final class TenantSecondLevelCacheFactoryTest extends TestCase
{
    /**
     * @param class-string $class
     */
    #[TestWith([Purchase::class])]
    #[TestWith([Gift::class])]
    public function testATenantScopedEntityIsRefused(string $class): void
    {
        $manager = $this->manager();
        $inner = self::createMock(CacheFactory::class);
        $inner->expects(self::never())->method('buildCachedEntityPersister');

        $this->expectException(MisconfiguredTenantScope::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The tenant-scoped entity "%s" is mapped to the second-level cache of Doctrine, whose keys do not name the tenant: `find()` would return the entity of another tenant. Remove its #[Cache] attribute, and that of the associations to it.', $class));

        new TenantSecondLevelCacheFactory($inner)->buildCachedEntityPersister($manager, self::createStub(EntityPersister::class), $manager->getClassMetadata($class));
    }

    public function testACollectionOfTenantScopedEntitiesIsRefused(): void
    {
        $manager = $this->manager();
        $inner = self::createMock(CacheFactory::class);
        $inner->expects(self::never())->method('buildCachedCollectionPersister');

        $this->expectException(MisconfiguredTenantScope::class);

        new TenantSecondLevelCacheFactory($inner)->buildCachedCollectionPersister($manager, self::createStub(CollectionPersister::class), $manager->getClassMetadata(Member::class)->getAssociationMapping('favourites'));
    }

    public function testEverythingElseIsLeftToTheFactoryOfTheApplication(): void
    {
        $manager = $this->manager();
        $member = $manager->getClassMetadata(Member::class);
        $notes = $member->getAssociationMapping('notes');
        [$entities, $collections] = [self::createStub(EntityPersister::class), self::createStub(CollectionPersister::class)];
        $built = [
            'buildCachedEntityPersister' => [[$manager, $entities, $member], self::createStub(CachedEntityPersister::class)],
            'buildCachedCollectionPersister' => [[$manager, $collections, $notes], self::createStub(CachedCollectionPersister::class)],
            'buildQueryCache' => [[$manager, 'region'], self::createStub(QueryCache::class)],
            'buildEntityHydrator' => [[$manager, $member], self::createStub(EntityHydrator::class)],
            'buildCollectionHydrator' => [[$manager, $notes], self::createStub(CollectionHydrator::class)],
            'getRegion' => [[['region' => 'members']], self::createStub(Region::class)],
            'getTimestampRegion' => [[], self::createStub(TimestampRegion::class)],
            'createCache' => [[$manager], self::createStub(Cache::class)],
        ];
        $inner = self::createMock(CacheFactory::class);

        foreach ($built as $method => [$arguments, $result]) {
            $inner->expects(self::once())->method($method)->with(...$arguments)->willReturn($result);
        }

        $factory = new TenantSecondLevelCacheFactory($inner);

        self::assertSame($built['buildCachedEntityPersister'][1], $factory->buildCachedEntityPersister($manager, $entities, $member));
        self::assertSame($built['buildCachedCollectionPersister'][1], $factory->buildCachedCollectionPersister($manager, $collections, $notes));
        self::assertSame($built['buildQueryCache'][1], $factory->buildQueryCache($manager, 'region'));
        self::assertSame($built['buildEntityHydrator'][1], $factory->buildEntityHydrator($manager, $member));
        self::assertSame($built['buildCollectionHydrator'][1], $factory->buildCollectionHydrator($manager, $notes));
        self::assertSame($built['getRegion'][1], $factory->getRegion(['region' => 'members']));
        self::assertSame($built['getTimestampRegion'][1], $factory->getTimestampRegion());
        self::assertSame($built['createCache'][1], $factory->createCache($manager));
    }

    /**
     * DoctrineBundle hands the factory over as a definition; an application may have put a service in its place.
     */
    public function testThePassWrapsTheFactoryOfEveryEntityManager(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('doctrine.entity_managers', ['uncached' => 'a', 'default' => 'b', 'reports' => 'c']);
        [$inline, $service] = [new Definition(CacheFactory::class), new Reference('app.cache_factory')];
        $container->register('doctrine.orm.default_second_level_cache.cache_configuration')->addMethodCall('setCacheLogger', ['logger'])->addMethodCall('setCacheFactory', [$inline])->addMethodCall('setRegionsConfiguration', ['regions']);
        $container->register('doctrine.orm.reports_second_level_cache.cache_configuration')->addMethodCall('setCacheFactory', [$service]);

        new TenantSecondLevelCachePass()->process($container);

        self::assertEquals([['setCacheLogger', ['logger']], ['setCacheFactory', [new Definition(TenantSecondLevelCacheFactory::class, [$inline])]], ['setRegionsConfiguration', ['regions']]], $container->getDefinition('doctrine.orm.default_second_level_cache.cache_configuration')->getMethodCalls());
        self::assertEquals([['setCacheFactory', [new Definition(TenantSecondLevelCacheFactory::class, [$service])]]], $container->getDefinition('doctrine.orm.reports_second_level_cache.cache_configuration')->getMethodCalls());
    }

    public function testWithoutDoctrineThePassDoesNothing(): void
    {
        $container = new ContainerBuilder();
        $before = $container->getServiceIds();

        new TenantSecondLevelCachePass()->process($container);

        self::assertSame($before, $container->getServiceIds());
    }

    private function manager(): EntityManagerInterface
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([__DIR__.'/Fixture/Switching'], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
    }
}
