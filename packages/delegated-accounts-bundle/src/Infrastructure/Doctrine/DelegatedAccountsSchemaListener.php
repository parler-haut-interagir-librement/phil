<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the stores' tables to the schema the ORM generates for their connection, as Symfony's own database stores do:
 * `doctrine:migrations:diff` writes the migration that creates them, `doctrine:schema:validate` keeps them.
 */
final readonly class DelegatedAccountsSchemaListener
{
    public function __construct(
        private Connection $connection,
        private ?DbalDelegationStore $delegations,
        private ?DbalActingStore $sessions,
    ) {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        if ($event->getEntityManager()->getConnection() !== $this->connection) {
            return;
        }

        $schema = $event->getSchema();

        if ($this->delegations instanceof DbalDelegationStore) {
            $schema = $this->delegations->configureSchema($schema);
        }

        if ($this->sessions instanceof DbalActingStore) {
            $schema = $this->sessions->configureSchema($schema);
        }

        $event->setSchema($schema);
    }
}
