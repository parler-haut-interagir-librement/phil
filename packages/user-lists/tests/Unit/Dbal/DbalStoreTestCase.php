<?php

declare(strict_types=1);

namespace Phil\UserLists\Tests\Unit\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\UserLists\Contract\UserListsStoreInterface;
use Phil\UserLists\Dbal\DbalUserListsStore;
use Phil\UserLists\Tests\Unit\StoreTestCase;

/**
 * The contract of the store on the database of a URL, its tables dropped and created again from its own schema before
 * each test.
 */
abstract class DbalStoreTestCase extends StoreTestCase
{
    protected ?Connection $connection = null;

    /**
     * The URL of the database, or `null` to skip the test.
     */
    abstract protected function url(): ?string;

    #[Override]
    protected function setUp(): void
    {
        $url = $this->url();

        if (null === $url) {
            self::markTestSkipped('Set the URL of the server to run this test against it.');
        }

        $this->connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite'])->parse($url));
        $schemaManager = $this->connection->createSchemaManager();

        foreach (['phil_user_list_member', 'phil_user_list_owner', 'phil_user_list'] as $table) {
            if ($schemaManager->tablesExist([$table])) {
                $this->connection->executeStatement('DROP TABLE '.$table);
            }
        }

        foreach (new DbalUserListsStore($this->connection)->configureSchema(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $statement) {
            $this->connection->executeStatement($statement);
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
    }

    #[Override]
    protected function store(): UserListsStoreInterface
    {
        return new DbalUserListsStore($this->connection());
    }

    protected function connection(): Connection
    {
        $this->assertInstanceOf(Connection::class, $this->connection);

        return $this->connection;
    }
}
