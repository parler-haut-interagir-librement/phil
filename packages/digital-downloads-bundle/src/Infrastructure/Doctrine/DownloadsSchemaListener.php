<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\DigitalDownloads\Doctrine\DownloadTables;

/**
 * Adds the tables of the rights and the download pages to the schema the ORM generates for their connection:
 * `doctrine:migrations:diff` writes the migration that creates them, `doctrine:schema:validate` keeps them.
 */
final readonly class DownloadsSchemaListener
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

        $event->setSchema(DownloadTables::configure($event->getSchema(), $this->connection->getDatabasePlatform()));
    }
}
