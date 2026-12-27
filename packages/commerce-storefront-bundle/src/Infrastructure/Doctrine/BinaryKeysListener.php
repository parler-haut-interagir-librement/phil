<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;

/**
 * Gives the order numbers and the customers of the bundle's entities the binary collation of MySQL and MariaDB as the ORM
 * loads their metadata: the checkout of `A-1` is never found for `a-1`, the orders `Ann` claimed are never listed for
 * `ann`, and the orders of a customer are joined to their checkouts by the index, which a comparison between two
 * collations gives up. `phil/commerce-bundle` does the same for its tables.
 */
final readonly class BinaryKeysListener
{
    /**
     * The fields that compare byte by byte, by entity.
     */
    public const array FIELDS = [
        Cart::class => ['orderNumber'],
        Checkout::class => ['orderNumber', 'claimedBy'],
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
