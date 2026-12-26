<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;

/**
 * Adds the four tables of the curated lists to the schema Doctrine compares with the database of their connection, so
 * that a migration creates them; the store builds them for that connection's platform.
 */
final readonly class CuratedListsSchemaListener
{
    public function __construct(
        private Connection $connection,
        private DbalCuratedListsStore $store,
    ) {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        if ($event->getEntityManager()->getConnection() !== $this->connection) {
            return;
        }

        $event->setSchema($this->store->configureSchema($event->getSchema()));
    }
}
