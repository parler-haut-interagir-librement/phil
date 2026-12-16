<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the lodging tables to the schema Doctrine compares with the database, so that migrations create them, built for
 * the platform of the connection.
 */
final readonly class LodgingSchemaListener
{
    public function __construct(
        private Connection $connection,
        private string $prefix = LodgingTables::DEFAULT_PREFIX,
    ) {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        if ($event->getEntityManager()->getConnection() !== $this->connection) {
            return;
        }

        $event->setSchema(LodgingTables::configure($event->getSchema(), $this->prefix, $this->connection->getDatabasePlatform()));
    }
}
