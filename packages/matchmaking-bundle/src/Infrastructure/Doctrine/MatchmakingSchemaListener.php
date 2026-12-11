<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the matchmaking tables to the schema Doctrine compares with the database, so that migrations create them,
 * built for the platform of the connection.
 */
final readonly class MatchmakingSchemaListener
{
    public function __construct(
        private Connection $connection,
        private string $prefix = MatchmakingTables::DEFAULT_PREFIX,
    ) {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        if ($event->getEntityManager()->getConnection() !== $this->connection) {
            return;
        }

        $event->setSchema(MatchmakingTables::configure($event->getSchema(), $this->prefix, $this->connection->getDatabasePlatform()));
    }
}
