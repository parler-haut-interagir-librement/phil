<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Doctrine;

use Doctrine\ORM\Cache;
use Doctrine\ORM\Cache\CacheFactory;
use Doctrine\ORM\Cache\CollectionHydrator;
use Doctrine\ORM\Cache\EntityHydrator;
use Doctrine\ORM\Cache\Persister\Collection\CachedCollectionPersister;
use Doctrine\ORM\Cache\Persister\Entity\CachedEntityPersister;
use Doctrine\ORM\Cache\QueryCache;
use Doctrine\ORM\Cache\Region;
use Doctrine\ORM\Cache\TimestampRegion;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\AssociationMapping;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Persisters\Collection\CollectionPersister;
use Doctrine\ORM\Persisters\Entity\EntityPersister;
use Override;
use Phil\TenancyBundle\Infrastructure\Exception\MisconfiguredTenantScope;

/**
 * Refuses the second-level cache of Doctrine to the tenant-scoped entities, and hands everything else to the factory
 * of the application.
 *
 * The key of a cached entity is its class and its identifier: `find()` returns it before any query, so no filter sees
 * it. A pool scoped to the active tenant does not make up for it: with the filter suspended for cross-tenant work, the
 * entity of another tenant would be stored among those of the active one.
 *
 * The unit of work asks the factory at the first use of each cached entity, in a tenant or not, whether its mapping
 * was just read or comes from a cache.
 *
 * @internal
 */
final readonly class TenantSecondLevelCacheFactory implements CacheFactory
{
    public function __construct(
        private CacheFactory $inner,
    ) {
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    #[Override]
    public function buildCachedEntityPersister(EntityManagerInterface $em, EntityPersister $persister, ClassMetadata $metadata): CachedEntityPersister
    {
        $this->refuseScoped($em, $metadata->getName());

        return $this->inner->buildCachedEntityPersister($em, $persister, $metadata);
    }

    #[Override]
    public function buildCachedCollectionPersister(EntityManagerInterface $em, CollectionPersister $persister, AssociationMapping $mapping): CachedCollectionPersister
    {
        $this->refuseScoped($em, $mapping->targetEntity);

        return $this->inner->buildCachedCollectionPersister($em, $persister, $mapping);
    }

    #[Override]
    public function buildQueryCache(EntityManagerInterface $em, ?string $regionName = null): QueryCache
    {
        return $this->inner->buildQueryCache($em, $regionName);
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    #[Override]
    public function buildEntityHydrator(EntityManagerInterface $em, ClassMetadata $metadata): EntityHydrator
    {
        return $this->inner->buildEntityHydrator($em, $metadata);
    }

    #[Override]
    public function buildCollectionHydrator(EntityManagerInterface $em, AssociationMapping $mapping): CollectionHydrator
    {
        return $this->inner->buildCollectionHydrator($em, $mapping);
    }

    /**
     * @param array<string, mixed> $cache
     */
    #[Override]
    public function getRegion(array $cache): Region
    {
        return $this->inner->getRegion($cache);
    }

    #[Override]
    public function getTimestampRegion(): TimestampRegion
    {
        return $this->inner->getTimestampRegion();
    }

    #[Override]
    public function createCache(EntityManagerInterface $entityManager): Cache
    {
        return $this->inner->createCache($entityManager);
    }

    /**
     * @param class-string $class
     */
    private function refuseScoped(EntityManagerInterface $manager, string $class): void
    {
        $root = $manager->getClassMetadata($class)->rootEntityName;

        if (null !== TenantColumn::field($manager->getClassMetadata($root))) {
            throw MisconfiguredTenantScope::secondLevelCache($class);
        }
    }
}
