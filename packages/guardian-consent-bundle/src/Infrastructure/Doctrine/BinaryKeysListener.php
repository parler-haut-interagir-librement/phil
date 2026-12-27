<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\GuardianConsentBundle\Domain\Model\MinorRecord;
use Phil\GuardianConsentBundle\Domain\Model\ProofRecord;
use Phil\GuardianConsentBundle\Domain\Model\RequestRecord;

/**
 * Gives the identifiers of the bundle's entities the binary collation of MySQL and MariaDB as the ORM loads their
 * metadata, so that the schema it generates, and the migration `doctrine:migrations:diff` writes, compare them byte by
 * byte: the consents of `Ann` are never read, exported or erased for `ann`. PostgreSQL's default collations are
 * deterministic and SQLite compares bytes: their columns keep the default, and the mapping stays the same for every
 * platform.
 */
final readonly class BinaryKeysListener
{
    /**
     * The fields compared byte by byte, by entity.
     */
    public const array FIELDS = [
        MinorRecord::class => ['member'],
        ProofRecord::class => ['member', 'guardian'],
        RequestRecord::class => ['member', 'guardian'],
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
