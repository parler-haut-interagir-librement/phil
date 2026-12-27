<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Phil\ActivitypubBundle\Domain\Contract\ServerFailureStore;
use Phil\ActivitypubBundle\Domain\ValueObject\ServerFailure;

/**
 * The servers that no longer answer, in the table `phil_activitypub_server_failures`.
 */
final readonly class DbalServerFailureStore implements ServerFailureStore
{
    private Rows $rows;

    public function __construct(
        private Connection $connection,
    ) {
        $this->rows = new Rows($connection);
    }

    public function find(string $host): ?ServerFailure
    {
        $row = $this->connection->fetchAssociative('SELECT since, last_try FROM '.FederationTables::SERVER_FAILURES.' WHERE host_hash = ?', [FederationTables::hashOf($host)]);

        return false === $row ? null : new ServerFailure(Rows::moment($row, 'since'), Rows::moment($row, 'last_try'));
    }

    public function save(string $host, ServerFailure $failure): void
    {
        $this->rows->save(FederationTables::SERVER_FAILURES, ['host_hash' => FederationTables::hashOf($host)], [
            'host' => $host,
            'since' => Rows::date($failure->since),
            'last_try' => Rows::date($failure->lastTry),
        ]);
    }

    public function remove(string $host): void
    {
        $this->connection->delete(FederationTables::SERVER_FAILURES, ['host_hash' => FederationTables::hashOf($host)]);
    }
}
