<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Integration\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the table of the entries to the schema Doctrine compares with the database, so that migrations create it,
 * built for the platform of the connection.
 */
final readonly class TimelineSchemaListener
{
    public function __construct(
        private Connection $connection,
        private string $prefix = TimelineTables::DEFAULT_PREFIX,
    ) {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        if ($event->getEntityManager()->getConnection() !== $this->connection) {
            return;
        }

        $event->setSchema(TimelineTables::configure($event->getSchema(), $this->prefix, $this->connection->getDatabasePlatform()));
    }
}
