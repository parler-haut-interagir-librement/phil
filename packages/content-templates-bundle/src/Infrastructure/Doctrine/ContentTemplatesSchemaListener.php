<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the tables of the templates and of their defaults to the schema the ORM generates for their connection:
 * `doctrine:migrations:diff` writes the migration that creates them, `doctrine:schema:validate` keeps them.
 */
final readonly class ContentTemplatesSchemaListener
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

        $event->setSchema(ContentTemplateTables::configure($event->getSchema(), $this->connection->getDatabasePlatform()));
    }
}
