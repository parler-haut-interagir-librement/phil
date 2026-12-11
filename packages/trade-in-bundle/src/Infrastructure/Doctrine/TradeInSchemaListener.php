<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the bundle's tables to the schema the ORM generates for its connection: `doctrine:migrations:diff` writes the
 * migration that creates them, `doctrine:schema:validate` keeps them.
 */
final readonly class TradeInSchemaListener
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

        $event->setSchema(TradeInTables::configure($event->getSchema(), $this->connection->getDatabasePlatform()));
    }
}
