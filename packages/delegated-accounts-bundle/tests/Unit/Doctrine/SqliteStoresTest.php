<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Unit\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalDelegationStore;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\Microseconds;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\TableName;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Both stores on SQLite in memory.
 */
#[CoversClass(DbalDelegationStore::class)]
#[CoversClass(DbalActingStore::class)]
#[CoversClass(Microseconds::class)]
#[CoversClass(TableName::class)]
final class SqliteStoresTest extends DbalStoresTestCase
{
    #[Override]
    protected function connect(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    #[Override]
    protected function foldCaseAndAccents(string $table): void
    {
        $definition = $this->connection->fetchOne('SELECT sql FROM sqlite_master WHERE name = ?', [$table]);
        self::assertIsString($definition);
        $this->connection->executeStatement('DROP TABLE '.$table);
        $this->connection->executeStatement(str_replace('VARCHAR(255)', 'VARCHAR(255) COLLATE NOCASE', $definition));
    }

    public function testTheIdentifiersCompareByteByByteOnMySqlOnly(): void
    {
        self::assertSame([null, null], $this->identifierOptions(new SQLitePlatform()));
        self::assertSame(['utf8mb4', 'utf8mb4_bin'], $this->identifierOptions(new MySQLPlatform()));
        self::assertSame(['utf8mb4', 'utf8mb4_bin'], $this->identifierOptions(new MariaDBPlatform()));
    }

    /**
     * @return array{?string, ?string} the character set and the collation of the actor
     */
    private function identifierOptions(AbstractPlatform $platform): array
    {
        $connection = self::createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);
        $actor = new DbalDelegationStore($connection)->configureSchema(Schema::editor()->create())->getTable(DbalDelegationStore::TABLE)->getColumn('actor_id');

        return [$actor->getCharset(), $actor->getCollation()];
    }
}
