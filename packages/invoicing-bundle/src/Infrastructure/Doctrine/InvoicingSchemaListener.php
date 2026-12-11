<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the bundle's table to the schema the ORM generates for its connection: `doctrine:migrations:diff` writes the
 * migration that creates it, `doctrine:schema:validate` keeps it.
 */
final readonly class InvoicingSchemaListener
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

        $event->setSchema(InvoicingTables::configure($event->getSchema(), $this->connection->getDatabasePlatform()));
    }
}
