<?php

declare(strict_types=1);

namespace Phil\CommerceSyndicationBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\CommerceSyndicationBundle\Domain\Model\LedgerEntry;
use Phil\CommerceSyndicationBundle\Domain\Model\PartnerReturn;
use Phil\CommerceSyndicationBundle\Domain\Model\PartnerShipment;

/**
 * Gives the order numbers, and the numbers of the parcels and returns that partners send, the binary collation of MySQL and
 * MariaDB as the ORM loads their metadata, so that the schema it generates, and the migration `doctrine:migrations:diff`
 * writes, compare them byte by byte, as `phil/commerce-bundle` does: the amount owed to a partner for the order `A-1` is
 * never taken for that of `a-1`. PostgreSQL's default collations are deterministic and SQLite compares bytes: their
 * columns keep the default, and the mapping stays the same for every platform.
 */
final readonly class BinaryKeysListener
{
    /**
     * The fields that compare byte by byte, by entity.
     */
    public const array FIELDS = [
        LedgerEntry::class => ['orderNumber', 'returnKey'],
        PartnerReturn::class => ['returnNumber', 'orderNumber'],
        PartnerShipment::class => ['shipment', 'orderNumber'],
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
