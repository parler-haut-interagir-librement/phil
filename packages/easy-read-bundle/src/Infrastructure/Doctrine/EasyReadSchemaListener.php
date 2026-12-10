<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the version tables to the schema Doctrine compares with the database, so that migrations create them, built for
 * the platform of the connection.
 */
final readonly class EasyReadSchemaListener
{
    public function __construct(
        private Connection $connection,
        private string $prefix = EasyReadTables::DEFAULT_PREFIX,
    ) {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        if ($event->getEntityManager()->getConnection() !== $this->connection) {
            return;
        }

        $event->setSchema(EasyReadTables::configure($event->getSchema(), $this->prefix, $this->connection->getDatabasePlatform()));
    }
}
