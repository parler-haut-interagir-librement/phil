<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\CommerceLogisticsBundle\Domain\Model\CostEntry;
use Phil\CommerceLogisticsBundle\Domain\Model\CostLayer;
use Phil\CommerceLogisticsBundle\Domain\Model\LineCancellation;
use Phil\CommerceLogisticsBundle\Domain\Model\PrintJob;
use Phil\CommerceLogisticsBundle\Domain\Model\Reservation;
use Phil\CommerceLogisticsBundle\Domain\Model\SerialNumber;
use Phil\CommerceLogisticsBundle\Domain\Model\Shipment;
use Phil\CommerceLogisticsBundle\Domain\Model\ShippingCost;
use Phil\CommerceLogisticsBundle\Domain\Model\ShippingDocument;
use Phil\CommerceLogisticsBundle\Domain\Model\StockMovement;
use Phil\CommerceLogisticsBundle\Domain\Model\WaveAssignment;

/**
 * Gives the order numbers, the references of the stock that hold one, the owners of the units and the actors the binary
 * collation of MySQL and MariaDB as the ORM loads their metadata, so that the schema it generates, and the migration
 * `doctrine:migrations:diff` writes, compare them byte by byte, as `phil/commerce-bundle` does: the units reserved for the
 * order `A-1` never ship with `a-1`, nor is its cost counted in the margin of the other. PostgreSQL's default collations
 * are deterministic and SQLite compares bytes: their columns keep the default, and the mapping stays the same for every
 * platform.
 */
final readonly class BinaryKeysListener
{
    /**
     * The fields that compare byte by byte, by entity.
     */
    public const array FIELDS = [
        CostEntry::class => ['owner', 'reference'],
        CostLayer::class => ['owner', 'reference'],
        LineCancellation::class => ['orderNumber'],
        PrintJob::class => ['orderNumber'],
        Reservation::class => ['orderNumber'],
        SerialNumber::class => ['orderNumber'],
        Shipment::class => ['orderNumber', 'forcedBy'],
        ShippingCost::class => ['orderNumber'],
        ShippingDocument::class => ['orderNumber'],
        StockMovement::class => ['reference'],
        WaveAssignment::class => ['orderNumber'],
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
