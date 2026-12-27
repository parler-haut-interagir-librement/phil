<?php

declare(strict_types=1);

namespace Phil\CommercePromotionsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\CommercePromotionsBundle\Domain\Model\PromotionCustomerUse;
use Phil\CommercePromotionsBundle\Domain\Model\PromotionRedemption;

/**
 * Gives the customers and the order numbers the binary collation of MySQL and MariaDB as the ORM loads their metadata, so
 * that the schema it generates, and the migration `doctrine:migrations:diff` writes, compare them byte by byte, as
 * `phil/commerce-bundle` does: the uses of a promotion by `Ann` never count against `ann`, and the order `a-1` redeems a
 * promotion that `A-1` redeemed. PostgreSQL's default collations are deterministic and SQLite compares bytes: their
 * columns keep the default, and the mapping stays the same for every platform.
 */
final readonly class BinaryKeysListener
{
    /**
     * The fields that compare byte by byte, by entity.
     */
    public const array FIELDS = [
        PromotionCustomerUse::class => ['customer'],
        PromotionRedemption::class => ['orderNumber', 'customer'],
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
