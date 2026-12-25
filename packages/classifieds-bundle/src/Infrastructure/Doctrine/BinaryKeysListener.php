<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Model\AdResponse;

/**
 * Gives the identifiers and keys of the entities the binary collation of MySQL and MariaDB, so that the schema and its
 * migrations compare them byte by byte: the ads of the member `Ann` are never those of `ann`. PostgreSQL and SQLite
 * compare them so already.
 */
final readonly class BinaryKeysListener
{
    /** The fields that compare byte by byte, by entity. */
    public const array FIELDS = [
        Ad::class => ['id', 'kind', 'author', 'areaKey', 'category', 'eventId'],
        AdResponse::class => ['id', 'author', 'respondent', 'openRespondent'],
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
