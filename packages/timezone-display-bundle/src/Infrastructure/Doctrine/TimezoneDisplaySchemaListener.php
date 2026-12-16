<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the table of the accounts' zones to the schema the ORM generates for its connection: `doctrine:migrations:diff`
 * writes the migration that creates it, `doctrine:schema:validate` keeps it.
 */
final readonly class TimezoneDisplaySchemaListener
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

        $event->setSchema(TimezoneDisplayTables::configure($event->getSchema(), $this->connection->getDatabasePlatform()));
    }
}
