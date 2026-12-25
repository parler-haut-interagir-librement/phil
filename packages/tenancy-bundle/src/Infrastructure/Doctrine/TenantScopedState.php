<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Doctrine;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\AssociationMapping;
use Doctrine\ORM\PersistentCollection;
use Doctrine\ORM\UnitOfWork;
use Phil\TenancyBundle\Infrastructure\Exception\UnwrittenTenantWork;
use WeakMap;

/**
 * What the unit of work of an entity manager holds of the tenant it acts in: the tenant-scoped entities of its identity
 * map, and the collections of tenant-scoped entities already loaded on entities every tenant shares.
 *
 * @internal
 */
final class TenantScopedState
{
    /**
     * The collections of tenant-scoped entities of each shared class read so far.
     *
     * @var WeakMap<EntityManagerInterface, array<class-string, array<string>>>
     */
    private WeakMap $collections;

    public function __construct()
    {
        $this->collections = new WeakMap();
    }

    /**
     * The work that {@see self::release()} would lose, or leave to be written under another tenant.
     *
     * @return iterable<UnwrittenTenantWork>
     */
    public function unwritten(EntityManagerInterface $manager): iterable
    {
        $unitOfWork = $manager->getUnitOfWork();
        $insertions = $unitOfWork->getScheduledEntityInsertions();

        if ([] !== $insertions) {
            foreach ($this->insertionsBehind($manager, $this->scopedEntities($manager)) as $entity) {
                yield UnwrittenTenantWork::insertion($entity::class);
            }

            foreach ($insertions as $entity) {
                foreach ($this->collectionsOf($manager, $entity) as $field) {
                    $value = $manager->getClassMetadata($entity::class)->getFieldValue($entity, $field);

                    if ($value instanceof Collection && !$value->isEmpty()) {
                        yield UnwrittenTenantWork::collection($entity::class, $field);
                    }
                }
            }
        }

        foreach ($this->sharedCollections($manager) as [$entity, $field]) {
            $value = $manager->getClassMetadata($entity::class)->getFieldValue($entity, $field);

            if ($value instanceof PersistentCollection ? $value->isDirty() : $value !== $this->original($unitOfWork, $entity, $field)) {
                yield UnwrittenTenantWork::collection($entity::class, $field);
            }
        }
    }

    /**
     * Detaches the tenant-scoped entities, except those scheduled for insertion or deletion, and returns each
     * collection of tenant-scoped entities to the state it had before it was loaded.
     */
    public function release(EntityManagerInterface $manager): void
    {
        foreach ($this->sharedCollections($manager) as [$entity, $field]) {
            $metadata = $manager->getClassMetadata($entity::class);
            $collection = $metadata->getFieldValue($entity, $field);

            if (!$collection instanceof PersistentCollection) {
                $collection = $this->original($manager->getUnitOfWork(), $entity, $field);

                if (!$collection instanceof PersistentCollection) {
                    continue;
                }

                // Replaced and never flushed: a flush would delete every row of the collection it replaces.
                $metadata->setFieldValue($entity, $field, $collection);
            }

            // Emptied and not only marked as unloaded: a flush reads the elements of a collection that is not loaded,
            // and would take the entities detached here for new ones. `PersistentCollection::clear()` would schedule
            // their deletion. Without the snapshot, a flush would delete what the tenant before had in it.
            $collection->unwrap()->clear();
            $collection->takeSnapshot();
            $collection->setInitialized(false);
        }

        foreach ($this->scopedEntities($manager) as $entity) {
            $manager->detach($entity);
        }
    }

    /**
     * The tenant-scoped entities a change of tenant detaches.
     *
     * @return iterable<object>
     */
    private function scopedEntities(EntityManagerInterface $manager): iterable
    {
        $unitOfWork = $manager->getUnitOfWork();

        foreach ($unitOfWork->getIdentityMap() as $class => $entities) {
            if (null === TenantColumn::field($manager->getClassMetadata($class))) {
                continue;
            }

            foreach ($entities as $entity) {
                if (!$unitOfWork->isScheduledForInsert($entity) && !$unitOfWork->isScheduledForDelete($entity)) {
                    yield $entity;
                }
            }
        }
    }

    /**
     * The insertions `EntityManager::detach()` would forget as it cascades from the entities, reached as it reaches
     * them: it stops at an entity that is not managed, and goes on through one scheduled for deletion.
     *
     * @param iterable<object> $entities
     *
     * @return iterable<object>
     */
    private function insertionsBehind(EntityManagerInterface $manager, iterable $entities): iterable
    {
        $unitOfWork = $manager->getUnitOfWork();
        $stack = [...$entities];
        $visited = [];

        while ([] !== $stack) {
            $entity = array_pop($stack);

            if (isset($visited[spl_object_id($entity)]) || $unitOfWork->isUninitializedObject($entity)) {
                continue;
            }

            $visited[spl_object_id($entity)] = true;

            if (\in_array($unitOfWork->getEntityState($entity, UnitOfWork::STATE_DETACHED), [UnitOfWork::STATE_NEW, UnitOfWork::STATE_DETACHED], true)) {
                continue;
            }

            if ($unitOfWork->isScheduledForInsert($entity)) {
                yield $entity;
            }

            $metadata = $manager->getClassMetadata($entity::class);

            foreach ($metadata->associationMappings as $association) {
                if ($association->isCascadeDetach()) {
                    array_push($stack, ...$this->related($metadata->getFieldValue($entity, $association->fieldName)));
                }
            }
        }
    }

    /**
     * The entities already behind an association, without loading any.
     *
     * @return list<object>
     */
    private function related(mixed $value): array
    {
        if ($value instanceof PersistentCollection) {
            $value = $value->unwrap();
        }

        if ($value instanceof Collection) {
            return array_values(array_filter($value->toArray(), is_object(...)));
        }

        return \is_object($value) ? [$value] : [];
    }

    /**
     * Each collection of tenant-scoped entities on a shared entity the manager has loaded.
     *
     * @return iterable<array{object, string}>
     */
    private function sharedCollections(EntityManagerInterface $manager): iterable
    {
        $unitOfWork = $manager->getUnitOfWork();

        foreach ($unitOfWork->getIdentityMap() as $entities) {
            foreach ($entities as $entity) {
                if ($unitOfWork->isUninitializedObject($entity) || $unitOfWork->isScheduledForInsert($entity)) {
                    continue;
                }

                foreach ($this->collectionsOf($manager, $entity) as $field) {
                    yield [$entity, $field];
                }
            }
        }
    }

    /**
     * @return array<string> the associations to several tenant-scoped entities of a shared entity; none for a
     *                       tenant-scoped one, which is detached with its collections
     */
    private function collectionsOf(EntityManagerInterface $manager, object $entity): array
    {
        $known = $this->collections[$manager] ?? [];

        if (!isset($known[$entity::class])) {
            $metadata = $manager->getClassMetadata($entity::class);
            $known[$entity::class] = $this->isScoped($manager, $entity::class) ? [] : array_map(
                static fn (AssociationMapping $association): string => $association->fieldName,
                array_filter($metadata->associationMappings, fn (AssociationMapping $association): bool => $association->isToMany() && $this->isScoped($manager, $association->targetEntity)),
            );
            $this->collections[$manager] = $known;
        }

        return $known[$entity::class];
    }

    /**
     * @param class-string $class
     */
    private function isScoped(EntityManagerInterface $manager, string $class): bool
    {
        return null !== TenantColumn::field($manager->getClassMetadata($manager->getClassMetadata($class)->rootEntityName));
    }

    private function original(UnitOfWork $unitOfWork, object $entity, string $field): mixed
    {
        return $unitOfWork->getOriginalEntityData($entity)[$field] ?? null;
    }
}
