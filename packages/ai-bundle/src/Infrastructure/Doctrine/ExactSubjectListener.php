<?php

declare(strict_types=1);

namespace Phil\AiBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\AiBundle\Domain\Model\JournalEntry;

/**
 * Makes the journal's subject compare byte for byte on MySQL and MariaDB, whose default collations fold case and
 * accents and whose `utf8mb4_bin` pads with spaces: `Alice`, `alice` and `alice ` are three subjects, never summed,
 * exported nor erased together. `utf8mb4_0900_bin` needs MySQL 8.0.17 or later. The other platforms compare strings
 * exactly already, and their mapping is left as it is.
 */
final class ExactSubjectListener
{
    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();
        $platform = $event->getObjectManager()->getConnection()->getDatabasePlatform();

        if (JournalEntry::class !== $metadata->getName() || !$platform instanceof AbstractMySQLPlatform) {
            return;
        }

        // The field maps no other option to keep.
        $metadata->getFieldMapping('subject')->options = ['charset' => 'utf8mb4', 'collation' => $platform instanceof MariaDBPlatform ? 'utf8mb4_nopad_bin' : 'utf8mb4_0900_bin'];
    }
}
