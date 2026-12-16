<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the tables of the marks to the schema the ORM generates for their connection: `doctrine:migrations:diff` writes
 * the migration that creates them, `doctrine:schema:validate` keeps them.
 */
final readonly class VerificationMarksSchemaListener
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

        $event->setSchema(VerificationMarksTables::configure($event->getSchema(), $this->connection->getDatabasePlatform()));
    }
}
