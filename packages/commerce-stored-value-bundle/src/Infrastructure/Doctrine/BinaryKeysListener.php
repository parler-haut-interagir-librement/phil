<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\Model\Movement;

/**
 * Gives the holders of store credit, the order numbers and the idempotency keys the binary collation of MySQL and MariaDB
 * as the ORM loads their metadata, so that the schema it generates, and the migration `doctrine:migrations:diff` writes,
 * compare them byte by byte, as `phil/commerce-bundle` does: `ann` never spends the credit of `Ann`, the order `a-1` gets
 * the gift cards it sold even when `A-1` got its own, and a grant is never taken for the replay of another. PostgreSQL's
 * default collations are deterministic and SQLite compares bytes: their columns keep the default, and the mapping stays
 * the same for every platform.
 */
final readonly class BinaryKeysListener
{
    /**
     * The fields that compare byte by byte, by entity.
     */
    public const array FIELDS = [
        Instrument::class => ['holder'],
        Movement::class => ['orderNumber', 'idempotencyKey'],
    ];

    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();
        $fields = self::FIELDS[$metadata->getName()] ?? [];

        if ([] === $fields || !$event->getObjectManager()->getConnection()->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            return;
        }

        foreach ($fields as $field) {
            $mapping = $metadata->getFieldMapping($field);
            $mapping->options = [...$mapping->options ?? [], 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_bin'];
        }
    }
}
