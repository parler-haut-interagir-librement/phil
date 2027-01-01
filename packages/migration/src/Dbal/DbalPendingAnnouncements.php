<?php

declare(strict_types=1);

namespace Phil\Migration\Dbal;

use Closure;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\Migration\Contract\PendingAnnouncements;

/**
 * Keeps the pending announcements in the database that is migrated, in a table that exists only while some wait: the
 * schema tools of Doctrine never see it otherwise.
 *
 * @phpstan-import-type Params from DriverManager
 */
final readonly class DbalPendingAnnouncements implements PendingAnnouncements
{
    public const string TABLE = 'phil_migration_pending';

    /**
     * @param Connection $connection         a connection with no transaction open: MySQL would commit it with the table
     * @param bool       $closesAfterEachUse whether the connection serves nothing else
     */
    public function __construct(
        private Connection $connection,
        private bool $closesAfterEachUse = false,
    ) {
    }

    /**
     * On a connection of its own, opened as the one the migrations run on. A failed migration may leave a transaction
     * open there, or, on MySQL, a transaction level DBAL still counts after a change of table closed the transaction.
     *
     * An SQLite database in memory lives in its connection alone, which is then shared.
     */
    public static function beside(Connection $migrated): self
    {
        $parameters = $migrated->getParams();

        if (true === ($parameters['memory'] ?? false)) {
            return new self($migrated);
        }

        // What waits is read where it was written, never on a replica that lags.
        $primary = $parameters['primary'] ?? null;
        // A persistent connection would be the one the migrations run on.
        unset($parameters['primary'], $parameters['replica'], $parameters['wrapperClass'], $parameters['persistent']);

        /** @var Params $parameters */
        $parameters = \is_array($primary) ? array_replace($parameters, $primary) : $parameters;

        // Not the whole configuration: its schema filter could hide the table.
        $configuration = new Configuration()->setMiddlewares($migrated->getConfiguration()->getMiddlewares());

        return new self(DriverManager::getConnection($parameters, $configuration), true);
    }

    #[Override]
    public function all(): array
    {
        return $this->use(static function (Connection $connection): array {
            if (!$connection->createSchemaManager()->tableExists(self::TABLE)) {
                return [];
            }

            $stored = $connection->fetchOne('SELECT announcements FROM '.self::TABLE);

            return \is_string($stored) ? StoredAnnouncements::decode($stored) : [];
        });
    }

    #[Override]
    public function replace(array $releases): void
    {
        $this->use(static function (Connection $connection) use ($releases): void {
            $schema = $connection->createSchemaManager();
            $exists = $schema->tableExists(self::TABLE);

            if ([] === $releases) {
                if ($exists) {
                    $schema->dropTable(self::TABLE);
                }

                return;
            }

            $announcements = StoredAnnouncements::encode($releases);

            if (!$exists) {
                $schema->createTable(self::table());
            }

            $connection->transactional(static function (Connection $connection) use ($announcements): void {
                $connection->executeStatement('DELETE FROM '.self::TABLE);
                $connection->insert(self::TABLE, ['id' => 1, 'announcements' => $announcements]);
            });
        });
    }

    private static function table(): Table
    {
        return Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('announcements')->setTypeName(Types::TEXT)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->create();
    }

    /**
     * @template T
     *
     * @param Closure(Connection): T $work
     *
     * @return T
     */
    private function use(Closure $work): mixed
    {
        try {
            return $work($this->connection);
        } finally {
            if ($this->closesAfterEachUse) {
                $this->connection->close();
            }
        }
    }
}
