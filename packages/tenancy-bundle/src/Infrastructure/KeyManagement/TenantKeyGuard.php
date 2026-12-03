<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\KeyManagement;

use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\PersistentCollection;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Infrastructure\Doctrine\EntityTenant;
use Phil\TenancyBundle\Infrastructure\Doctrine\TenantColumn;
use Phil\TenancyBundle\Infrastructure\Exception\TenantKeyRefused;

/**
 * Refuses a flush that would encrypt a value of a tenant-scoped entity under the key of another tenant than its own.
 *
 * {@see TenantScopedEnvelopes} encrypts under the key of the active tenant, since the encrypter never sees the entity.
 * Every insertion or update that writes a value, other than `null`, to an encrypted column of a tenant-scoped entity
 * therefore needs the entity's own tenant active, even when the Doctrine filter is disabled or suspended for work
 * across tenants: otherwise destroying the keys of its tenant would leave the value readable, and destroying those of
 * the active tenant would lose it.
 */
final readonly class TenantKeyGuard
{
    public function __construct(
        private TenantEncryptedColumns $columns,
        private TenantContext $tenants,
    ) {
    }

    public function onFlush(OnFlushEventArgs $event): void
    {
        $manager = $event->getObjectManager();
        $unitOfWork = $manager->getUnitOfWork();
        $active = $this->tenants->current()?->value;

        foreach ([$unitOfWork->getScheduledEntityInsertions(), $unitOfWork->getScheduledEntityUpdates()] as $entities) {
            foreach ($entities as $entity) {
                $metadata = $manager->getClassMetadata($entity::class);
                $fields = $this->columns->fieldsOf($metadata->getName());

                if (!$this->encrypts($fields, $unitOfWork->getEntityChangeSet($entity))) {
                    continue;
                }

                $field = TenantColumn::field($manager->getClassMetadata($metadata->rootEntityName));
                $tenant = null === $field ? null : EntityTenant::of($manager, $metadata, $field, $entity);

                if (null === $active || $tenant !== $active) {
                    throw TenantKeyRefused::ofEntity($metadata->getName(), $tenant, $active);
                }
            }
        }
    }

    /**
     * Whether the change set writes a value other than `null` to one of the encrypted fields.
     *
     * @param list<string>                                                               $fields
     * @param array<string, array{mixed, mixed}|PersistentCollection<array-key, object>> $changes
     */
    private function encrypts(array $fields, array $changes): bool
    {
        foreach ($fields as $field) {
            $change = $changes[$field] ?? null;

            if (\is_array($change) && null !== $change[1]) {
                return true;
            }
        }

        return false;
    }
}
