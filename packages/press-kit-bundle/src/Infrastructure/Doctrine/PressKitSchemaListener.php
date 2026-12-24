<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the table of the press kits to the schema Doctrine compares with the database, so that migrations create it,
 * built for the platform of the connection.
 */
final readonly class PressKitSchemaListener
{
    public function __construct(
        private Connection $connection,
        private string $prefix = PressKitTables::DEFAULT_PREFIX,
    ) {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        if ($event->getEntityManager()->getConnection() !== $this->connection) {
            return;
        }

        $event->setSchema(PressKitTables::configure($event->getSchema(), $this->prefix, $this->connection->getDatabasePlatform()));
    }
}
