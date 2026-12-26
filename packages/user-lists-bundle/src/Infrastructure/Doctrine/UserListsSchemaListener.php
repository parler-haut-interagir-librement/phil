<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\UserLists\Dbal\DbalUserListsStore;

/**
 * Adds the three tables of the lists to the schema Doctrine compares with the database of their connection, so that a
 * migration creates them; the store builds them for that connection's platform.
 */
final readonly class UserListsSchemaListener
{
    public function __construct(
        private Connection $connection,
        private DbalUserListsStore $store,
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
