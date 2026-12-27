<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnCreditNote;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnOrderLock;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnRequest;

/**
 * Gives the order numbers of the module's tables the binary collation of MySQL and MariaDB as the ORM loads their
 * metadata, so that the schema it generates, and the migration `doctrine:migrations:diff` writes, compare them byte by
 * byte, as `phil/commerce-bundle` does: the returns of the order `A-1` are never counted against `a-1`, and each order has
 * its own lock. PostgreSQL's default collations are deterministic and SQLite compares bytes: their columns keep the
 * default, and the mapping stays the same for every platform.
 */
final readonly class BinaryKeysListener
{
    /**
     * The fields that compare byte by byte, by entity.
     */
    public const array FIELDS = [
        ReturnOrderLock::class => ['orderNumber'],
        ReturnRequest::class => ['orderNumber'],
        ReturnCreditNote::class => ['orderNumber'],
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
