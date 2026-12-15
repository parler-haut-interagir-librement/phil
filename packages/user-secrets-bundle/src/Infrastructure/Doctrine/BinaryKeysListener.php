<?php

declare(strict_types=1);

namespace Phil\UserSecretsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\UserSecretsBundle\Domain\Model\StoredSecret;

/**
 * Makes the key of the table compare byte for byte on MySQL and MariaDB, whose default collations fold case and
 * accents: the owner and the name take `utf8mb4_bin`, so that the owners `Alice` and `alice` never read, replace or
 * erase each other's secrets. The other platforms compare strings exactly already, and their mapping is left as it is.
 */
final class BinaryKeysListener
{
    private const array FIELDS = ['owner', 'name'];

    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();

        if (StoredSecret::class !== $metadata->getName() || !$event->getObjectManager()->getConnection()->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            return;
        }

        // Neither field maps other options to keep.
        foreach (self::FIELDS as $field) {
            $metadata->getFieldMapping($field)->options = ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_bin'];
        }
    }
}
