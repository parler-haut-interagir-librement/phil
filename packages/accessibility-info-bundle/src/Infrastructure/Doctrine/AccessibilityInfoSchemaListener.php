<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the tables of the bundle to the schema of its connection, and only of its connection.
 */
final readonly class AccessibilityInfoSchemaListener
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

        $event->setSchema(AccessibilityInfoTables::configure($event->getSchema(), $this->connection->getDatabasePlatform()));
    }
}
