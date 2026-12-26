<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the ledger to the schema Doctrine compares with the database, so that a migration creates it.
 */
final readonly class ReputationSchemaListener
{
    public function __construct(
        private Connection $connection,
        private string $prefix = ReputationTables::DEFAULT_PREFIX,
    ) {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        if ($event->getEntityManager()->getConnection() !== $this->connection) {
            return;
        }

        $event->setSchema(ReputationTables::configure($event->getSchema(), $this->prefix, $this->connection->getDatabasePlatform()));
    }
}
