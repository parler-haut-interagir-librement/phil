<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the table of the transfers to the schema the ORM generates for its connection: `doctrine:migrations:diff` writes
 * the migration that creates it, `doctrine:schema:validate` keeps it.
 */
final readonly class OwnershipTransferSchemaListener
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        if ($event->getEntityManager()->getConnection() !== $this->connection) {
            return;
        }

        $event->setSchema(OwnershipTransferTables::configure($event->getSchema(), $this->connection->getDatabasePlatform()));
    }
}
