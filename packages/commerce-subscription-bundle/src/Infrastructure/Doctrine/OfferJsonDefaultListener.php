<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;

/**
 * Leaves the dunning stages of the offers without a database default on MySQL, which refuses one on a JSON column
 * (error 1101) and so refused the table. The entity always writes the column. MariaDB, PostgreSQL and SQLite accept the
 * default and keep it.
 */
final readonly class OfferJsonDefaultListener
{
    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();

        if (Offer::class !== $metadata->getName() || !$event->getObjectManager()->getConnection()->getDatabasePlatform() instanceof MySQLPlatform) {
            return;
        }

        $mapping = $metadata->getFieldMapping('dunning');
        $options = $mapping->options ?? [];
        unset($options['default']);
        $mapping->options = $options;
    }
}
