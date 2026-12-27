<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\LocaleBundle\Domain\Model\AccountLocale;

/**
 * Gives the account's identifier the binary collation of MySQL and MariaDB as the ORM loads its metadata, so that `ann`
 * and `Ann` stay two accounts, as PostgreSQL and SQLite keep them.
 */
final readonly class BinaryKeysListener
{
    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();

        if (AccountLocale::class !== $metadata->getName() || !$event->getObjectManager()->getConnection()->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            return;
        }

        $mapping = $metadata->getFieldMapping('account');
        $mapping->options = [...$mapping->options ?? [], 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_bin'];
    }
}
