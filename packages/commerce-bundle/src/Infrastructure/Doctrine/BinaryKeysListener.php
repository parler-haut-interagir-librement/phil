<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\CommerceBundle\Domain\Model\DeferredSale;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\OrderChange;
use Phil\CommerceBundle\Domain\Model\OrderStateChange;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Model\PaymentLink;
use Phil\CommerceBundle\Domain\Model\Quote;
use Phil\CommerceBundle\Domain\Model\Receipt;
use Phil\CommerceBundle\Domain\Model\Refund;
use Phil\CommerceBundle\Domain\Model\WishList;

/**
 * Gives the identifiers of the bundle's entities the binary collation of MySQL and MariaDB as the ORM loads their
 * metadata, so that the schema it generates, and the migration `doctrine:migrations:diff` writes, compare them byte by
 * byte: the order `A-1` is never found for `a-1`, the orders and the wish lists of `Ann` are never listed for `ann`, and
 * a notification of the provider about the payment `pi_3AbC` never applies to `pi_3abc`. The order number and the
 * identifier of a person take it in every table that holds them, since a comparison between two collations gives up the
 * index. PostgreSQL's default collations are deterministic and SQLite compares bytes: their columns keep the default, and
 * the mapping stays the same for every platform.
 */
final readonly class BinaryKeysListener
{
    /**
     * The fields that compare byte by byte, by entity.
     */
    public const array FIELDS = [
        WishList::class => ['id', 'owner'],
        Order::class => ['number', 'customer'],
        Payment::class => ['method', 'externalReference', 'orderNumber', 'chargeKey'],
        Receipt::class => ['orderNumber'],
        Quote::class => ['orderNumber', 'customer'],
        Refund::class => ['orderNumber', 'grantedBy', 'executedBy'],
        DeferredSale::class => ['orderNumber'],
        PaymentLink::class => ['orderNumber'],
        OrderChange::class => ['orderNumber', 'preparedBy', 'confirmedBy'],
        OrderStateChange::class => ['orderNumber', 'actor'],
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
