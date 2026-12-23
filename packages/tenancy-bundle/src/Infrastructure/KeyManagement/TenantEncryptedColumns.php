<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\KeyManagement;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\FieldMapping;
use Doctrine\Persistence\ManagerRegistry;
use Phil\TenancyBundle\Infrastructure\Doctrine\TenantColumn;
use Phil\TenancyBundle\Infrastructure\Exception\MisconfiguredTenantScope;
use ReflectionProperty;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The columns of the tenant-scoped entities that carry `#[Encrypted]`, read once from the metadata of every entity
 * manager: the scopes of their data keys, and their fields, by entity.
 *
 * A column that names its key has that key for scope. A column that omits it has the scope Symfony's
 * `EncryptedColumnListener` derives from its physical schema, table and column, computed here the same way, on the
 * table that holds the column in a joined inheritance.
 *
 * The metadata is read on the first question, then kept for the life of the service: it is the mapping of the
 * application, the same for every request and every message, never the data of one of them.
 *
 * With a cache, the answer is also kept from one process to the next: under PHP-FPM, each request that flushes would
 * otherwise load the metadata of every entity. The key carries the build of the container, so that a new container reads
 * the mapping again.
 */
final class TenantEncryptedColumns
{
    private const string CACHE_KEY = 'phil_tenancy.encrypted_columns.';

    /**
     * @var array{scopes: array<string, class-string>, fields: array<string, list<string>>}|null
     */
    private ?array $columns = null;

    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly ?CacheInterface $cache = null,
        private readonly string $build = '',
    ) {
    }

    /**
     * Whether the scope is the one of an encrypted column of a tenant-scoped entity.
     *
     * @throws MisconfiguredTenantScope when a key is named both by a column of a tenant-scoped entity and by a column
     *                                  of an entity that is not
     */
    public function covers(string $scope): bool
    {
        return isset($this->columns()['scopes'][$scope]);
    }

    /**
     * The encrypted fields of a tenant-scoped entity, none for another entity.
     *
     * @return list<string>
     *
     * @throws MisconfiguredTenantScope when a key is named both by a column of a tenant-scoped entity and by a column
     *                                  of an entity that is not
     */
    public function fieldsOf(string $entity): array
    {
        return $this->columns()['fields'][$entity] ?? [];
    }

    /**
     * @return array{scopes: array<string, class-string>, fields: array<string, list<string>>}
     */
    private function columns(): array
    {
        return $this->columns ??= $this->cache instanceof CacheInterface
            ? $this->cache->get(self::CACHE_KEY.$this->build, $this->find(...))
            : $this->find();
    }

    /**
     * @return array{scopes: array<string, class-string>, fields: array<string, list<string>>}
     */
    private function find(): array
    {
        $scoped = [];
        $shared = [];
        $fields = [];

        foreach ($this->doctrine->getManagers() as $manager) {
            if (!$manager instanceof EntityManagerInterface) {
                continue;
            }

            $factory = $manager->getMetadataFactory();

            foreach ($factory->getAllMetadata() as $metadata) {
                if ($metadata->isMappedSuperclass || $metadata->isEmbeddedClass) {
                    continue;
                }

                $tenantScoped = null !== TenantColumn::field($factory->getMetadataFor($metadata->rootEntityName));

                foreach ($metadata->fieldMappings as $mapping) {
                    $scope = $this->scopeOf($manager, $metadata, $mapping);

                    if (null === $scope) {
                        continue;
                    }

                    if (!$tenantScoped) {
                        $shared[$scope] = $metadata->getName();

                        continue;
                    }

                    $scoped[$scope] = $metadata->getName();
                    $fields[$metadata->getName()][] = $mapping->fieldName;
                }
            }
        }

        foreach (array_intersect_key($scoped, $shared) as $scope => $entity) {
            throw MisconfiguredTenantScope::sharedKey($scope, $entity, $shared[$scope]);
        }

        return ['scopes' => $scoped, 'fields' => $fields];
    }

    /**
     * The scope of the data key of an encrypted column, `null` for a column that is not encrypted.
     *
     * @param ClassMetadata<object> $metadata
     */
    private function scopeOf(EntityManagerInterface $manager, ClassMetadata $metadata, FieldMapping $mapping): ?string
    {
        $property = new ReflectionProperty($mapping->originalClass ?? $mapping->declared ?? $metadata->getName(), $mapping->originalField ?? $mapping->fieldName);
        $attribute = $property->getAttributes(Encrypted::class)[0] ?? null;

        if (null === $attribute) {
            return null;
        }

        $key = $attribute->newInstance()->key;

        if (null !== $key) {
            return $key;
        }

        $owner = $metadata->isInheritanceTypeJoined() && null !== $mapping->inherited ? $manager->getMetadataFactory()->getMetadataFor($mapping->inherited) : $metadata;

        return 'orm:'.hash('sha256', $this->serialized([$owner->getSchemaName(), $owner->getTableName(), $mapping->columnName]));
    }

    /**
     * The form PHP's `serialize()` gives a list of strings and nulls, which Symfony hashes into the scope it derives.
     *
     * @param list<?string> $values
     */
    private function serialized(array $values): string
    {
        $items = '';

        foreach ($values as $index => $value) {
            $items .= 'i:'.$index.';'.(null === $value ? 'N;' : 's:'.\strlen($value).':"'.$value.'";');
        }

        return 'a:'.\count($values).':{'.$items.'}';
    }
}
