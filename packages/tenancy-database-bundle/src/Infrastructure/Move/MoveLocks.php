<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Infrastructure\Move;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotMoved;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\PinnedConnection;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\TenantDatabaseRouter;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\Lock;
use Symfony\Component\Lock\LockInterface;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Lock\Store\DoctrineDbalMysqlStore;
use Symfony\Component\Lock\Store\DoctrineDbalPostgreSqlStore;

/**
 * The lock of the move of each tenant, held by the server of the shared database: `GET_LOCK()` on MySQL and MariaDB,
 * an advisory lock on PostgreSQL. It belongs to a connection of its own, open for the length of the move: a process
 * that dies releases it, and nothing expires while a long move goes on.
 *
 * PostgreSQL needs a direct connection, or a pooler in session mode.
 */
final readonly class MoveLocks
{
    /**
     * @param ?PersistingStoreInterface $store another store, for the server that has none of these locks
     */
    public function __construct(
        private Connection $connection,
        private TenantDatabaseRouter $router,
        private ?PersistingStoreInterface $store = null,
    ) {
    }

    /**
     * @throws TenantNotMoved when the server has no lock a move can hold
     */
    public function of(TenantId $tenant): LockInterface
    {
        // Named after the shared database too: a lock of MySQL is the whole server's, which may hold several applications.
        $connection = PinnedConnection::shared($this->connection, $this->router);
        $key = new Key(\sprintf('phil_tenancy_database.move:%s:%s', $connection->getDatabase() ?? '', $tenant->value));

        return new Lock($key, $this->store ?? $this->serverStore($connection, $tenant), null, false);
    }

    private function serverStore(Connection $connection, TenantId $tenant): PersistingStoreInterface
    {
        $platform = $connection->getDatabasePlatform();

        return match (true) {
            $platform instanceof AbstractMySQLPlatform => new DoctrineDbalMysqlStore($connection),
            $platform instanceof PostgreSQLPlatform => new DoctrineDbalPostgreSqlStore($connection),
            default => throw TenantNotMoved::noLock($tenant),
        };
    }
}
