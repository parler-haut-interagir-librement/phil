<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\AvailabilityBundle\Domain\Model\ResourceProfile;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\AvailabilityBundle\Domain\Model\StoredDate;
use Phil\AvailabilityBundle\Domain\Model\StoredFeedState;

/**
 * Gives the tables the prefix of the configuration, and the identifiers compared byte by byte the binary collation of
 * MySQL and MariaDB: the absences of `Ann` are never those of `ann`. PostgreSQL and SQLite already compare that way.
 */
final readonly class MappingListener
{
    public const string PREFIX = 'phil_availability_';

    private const array TABLES = [
        StoredAbsence::class => 'absence',
        StoredDate::class => 'date',
        ResourceProfile::class => 'resource',
        StoredFeedState::class => 'feed',
    ];

    /**
     * The fields compared byte by byte, by entity.
     */
    public const array FIELDS = [
        ResourceProfile::class => ['person'],
        StoredFeedState::class => ['feed'],
    ];

    public function __construct(
        private string $prefix = self::PREFIX,
    ) {
    }

    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();
        $table = self::TABLES[$metadata->getName()] ?? null;

        if (null === $table) {
            return;
        }

        if (self::PREFIX !== $this->prefix) {
            $metadata->setPrimaryTable(['name' => $this->prefix.$table]);
        }

        if (!$event->getObjectManager()->getConnection()->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            return;
        }

        foreach (self::FIELDS[$metadata->getName()] ?? [] as $field) {
            $mapping = $metadata->getFieldMapping($field);
            $mapping->options = [...$mapping->options ?? [], 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_bin'];
        }
    }
}
