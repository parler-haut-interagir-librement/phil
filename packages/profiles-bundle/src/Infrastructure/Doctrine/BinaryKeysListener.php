<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\Model\ProfileField;

/**
 * Gives the identifiers of the bundle's entities the binary collation of MySQL and MariaDB as the ORM loads their
 * metadata, so that the schema it generates, and the migration `doctrine:migrations:diff` writes, compare them byte by
 * byte: the profile, the fields and the former names of `Ann` are never those of `ann`. PostgreSQL's default collations
 * are deterministic and SQLite compares bytes: their columns keep the default, and the mapping stays the same for every
 * platform.
 */
final readonly class BinaryKeysListener
{
    /**
     * The fields compared byte by byte, by entity.
     */
    public const array FIELDS = [
        DisplayNameChange::class => ['member'],
        Profile::class => ['member'],
        ProfileField::class => ['member'],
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
