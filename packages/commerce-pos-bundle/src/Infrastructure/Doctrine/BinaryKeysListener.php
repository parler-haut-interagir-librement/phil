<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\CommercePosBundle\Domain\Model\CashierPin;
use Phil\CommercePosBundle\Domain\Model\CashMovement;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Domain\Model\HeldSale;
use Phil\CommercePosBundle\Domain\Model\Layaway;
use Phil\CommercePosBundle\Domain\Model\LineNote;
use Phil\CommercePosBundle\Domain\Model\RegisterSale;
use Phil\CommercePosBundle\Domain\Model\SessionPayment;

/**
 * Gives the order numbers, the lines of the orders and the identifiers of people the binary collation of MySQL and MariaDB
 * as the ORM loads their metadata, so that the schema it generates, and the migration `doctrine:migrations:diff` writes,
 * compare them byte by byte, as `phil/commerce-bundle` does: the PIN of `Ann` never opens the register for `ann`, and the
 * sale `a-1` is held beside `A-1`. PostgreSQL's default collations are deterministic and SQLite compares bytes: their
 * columns keep the default, and the mapping stays the same for every platform.
 */
final readonly class BinaryKeysListener
{
    /**
     * The fields that compare byte by byte, by entity.
     */
    public const array FIELDS = [
        CashMovement::class => ['by'],
        CashSession::class => ['openedBy', 'closedBy', 'approvedBy'],
        CashierPin::class => ['user'],
        HeldSale::class => ['orderNumber', 'heldBy'],
        Layaway::class => ['orderNumber', 'customer'],
        LineNote::class => ['orderNumber', 'line'],
        RegisterSale::class => ['orderNumber', 'by'],
        SessionPayment::class => ['orderNumber'],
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
