<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\Schema;
use Override;
use PDO;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Domain\Exception\InvalidStoredMention;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\MentionStatus;
use Phil\WebmentionBundle\Infrastructure\Doctrine\DbalMentionStore;
use Phil\WebmentionBundle\Infrastructure\Doctrine\MentionTables;
use Phil\WebmentionBundle\Tests\Fixtures\ServerOnSqlite;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(DbalMentionStore::class)]
#[CoversClass(MentionTables::class)]
final class DbalMentionStoreTest extends MentionStoreContract
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (MentionTables::configure(Schema::editor()->create(), $this->connection->getDatabasePlatform())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    #[Override]
    protected function store(): MentionStore
    {
        return new DbalMentionStore($this->connection);
    }

    public function testTheRowHoldsTheSearchedColumnsAndTheMentionInJson(): void
    {
        $this->store()->save(Web::mention()->verified(MentionKind::Like, null, 'Été', null, false, Web::at()));

        $row = $this->connection->fetchAssociative('SELECT * FROM '.MentionTables::MENTIONS);

        self::assertIsArray($row);
        self::assertSame(Web::ID, $row['id']);
        self::assertSame(hash('sha256', Web::SOURCE."\n".Web::TARGET), $row['pair_hash']);
        self::assertSame(hash('sha256', Web::TARGET), $row['target_hash']);
        self::assertSame('held', $row['status']);
        self::assertEquals(0, $row['due']);
        $this->store()->save(Web::mention());
        self::assertEquals(1, $this->connection->fetchOne('SELECT due FROM '.MentionTables::MENTIONS));
        self::assertSame('2026-12-05 10:00:00', $row['received_at']);
        self::assertIsString($row['mention']);
        self::assertStringContainsString('"content":"Été"', $row['mention']);
        self::assertStringContainsString('"source":"https://source.example/notes/1"', $row['mention']);
    }

    public function testASavedMentionKeepsOneRow(): void
    {
        $store = $this->store();
        $store->save(Web::mention());
        $store->save(Web::mention()->unreachable());

        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM '.MentionTables::MENTIONS));
        self::assertSame('rejected', $this->connection->fetchOne('SELECT status FROM '.MentionTables::MENTIONS));
    }

    public function testTheSamePairCannotBeKeptTwice(): void
    {
        $this->store()->save(Web::mention());

        $this->expectException(Exception::class);

        $this->store()->save(Web::mention(id: str_repeat('b', 32)));
    }

    public function testAFailedSaveLeavesNoTransaction(): void
    {
        $this->connection->executeStatement('CREATE TRIGGER refuse BEFORE INSERT ON '.MentionTables::MENTIONS." BEGIN SELECT RAISE(ABORT, 'refused'); END");

        try {
            $this->store()->save(Web::mention());
            self::fail('The failure went unnoticed.');
        } catch (Exception) {
        }

        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testACollisionOfHashesNeverGivesAnotherPagesMention(): void
    {
        $this->store()->save(Web::mention()->decided(true));
        $this->connection->executeStatement('UPDATE '.MentionTables::MENTIONS.' SET pair_hash = ?, target_hash = ?', [
            hash('sha256', 'https://source.example/x'."\n".'https://example.com/x'),
            hash('sha256', 'https://example.com/x'),
        ]);

        self::assertNull($this->store()->findPair(Web::url('https://source.example/x'), Web::url('https://example.com/x')));
        self::assertSame([], $this->store()->forTarget(Web::url('https://example.com/x'), [MentionStatus::Approved]));
    }

    public function testAMentionOfAnotherTargetIsLeftOutWhateverItsPlace(): void
    {
        $this->store()->save(Web::mention('https://source.example/1', 'https://example.com/x', str_repeat('a', 32), '2026-12-05 09:00:00')->decided(true));
        $this->store()->save(Web::mention('https://source.example/2', id: str_repeat('b', 32))->decided(true));
        $this->connection->executeStatement('UPDATE '.MentionTables::MENTIONS.' SET target_hash = ? WHERE id = ?', [hash('sha256', Web::TARGET), str_repeat('a', 32)]);

        self::assertSame([0 => str_repeat('b', 32)], array_map(static fn (Mention $mention): string => $mention->id, $this->store()->forTarget(Web::url(Web::TARGET), [MentionStatus::Approved])));
    }

    #[TestWith(['12', 'the row is not a JSON object.'])]
    #[TestWith(['{"id": 1}', '"id" is not text.'])]
    public function testABrokenRowIsRefused(string $json, string $reason): void
    {
        $this->store()->save(Web::mention());
        $this->connection->executeStatement('UPDATE '.MentionTables::MENTIONS.' SET mention = ?', [$json]);

        $this->expectExceptionObject(InvalidStoredMention::because($reason));

        $this->store()->find(Web::ID);
    }

    #[TestWith(['{"id": 1}'])]
    #[TestWith(['{'])]
    public function testABrokenRowIsErasedAllTheSame(string $json): void
    {
        $this->store()->save(Web::mention());
        $this->connection->executeStatement('UPDATE '.MentionTables::MENTIONS.' SET mention = ?', [$json]);

        self::assertNull($this->store()->remove(Web::ID));
        self::assertEquals(0, $this->connection->fetchOne('SELECT COUNT(*) FROM '.MentionTables::MENTIONS));
    }

    public function testARowThatIsNotTextIsRefused(): void
    {
        $this->connection->executeStatement('DROP TABLE '.MentionTables::MENTIONS);
        $this->connection->executeStatement('CREATE TABLE '.MentionTables::MENTIONS.' (id TEXT, pair_hash TEXT, target_hash TEXT, status TEXT, due INTEGER, received_at TEXT, attempts INTEGER, attempted_at TEXT, mention INTEGER)');
        $this->connection->executeStatement('INSERT INTO '.MentionTables::MENTIONS." VALUES ('a', 'b', 'c', 'pending', 1, '2026-12-05 10:00:00', 0, NULL, 12)");

        $this->expectExceptionObject(InvalidStoredMention::because('the row is not text.'));

        $this->store()->due(1);
    }

    public function testAChangeLocksTheRowItReads(): void
    {
        $server = $this->server(new PostgreSQLPlatform());
        $store = new DbalMentionStore($server->connection);
        $store->save(Web::mention());

        $server->rowLocks = [];

        $store->change(Web::ID, static fn (Mention $kept): Mention => $kept->decided(true));

        self::assertSame(['SELECT mention FROM phil_webmention_mentions WHERE id = ? FOR UPDATE'], $server->rowLocks);
    }

    public function testAChangeKeepsTheOtherWritersOfSqliteOut(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'webmention');
        self::assertIsString($file);

        try {
            [$one, $other] = array_map(static fn (): Connection => DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $file, 'driverOptions' => [PDO::ATTR_TIMEOUT => 0]]), [1, 2]);

            foreach (MentionTables::configure(Schema::editor()->create(), new SQLitePlatform())->toSql(new SQLitePlatform()) as $sql) {
                $one->executeStatement($sql);
            }

            $store = new DbalMentionStore($one);
            $store->save(Web::mention());
            $kept = $store->change(Web::ID, static function (Mention $kept) use ($other): Mention {
                try {
                    $other->executeStatement('BEGIN IMMEDIATE');
                } catch (LockWaitTimeoutException) {
                    return $kept->decided(true);
                }

                return $kept;
            });

            self::assertSame(MentionStatus::Approved, $kept?->status);
        } finally {
            unlink($file);
        }
    }

    public function testPostgreSqlAdmitsUnderALockOfTheTransaction(): void
    {
        $server = $this->server(new PostgreSQLPlatform());
        $store = new DbalMentionStore($server->connection);

        self::assertTrue($store->admit(Web::mention(), 1));
        self::assertFalse($store->admit(Web::mention('https://source.example/2', id: str_repeat('b', 32)), 1));
        self::assertSame(array_fill(0, 2, 'lock 7741082550316029 in a transaction'), $server->calls);
        self::assertFalse($server->connection->isTransactionActive());
    }

    public function testMySqlAdmitsUnderALockOfTheDatabaseThenGivesItBack(): void
    {
        $server = $this->server(new MySQLPlatform());
        $store = new DbalMentionStore($server->connection);
        $name = 'phil_webmention.'.substr(hash('sha256', 'site'), 0, 40);

        self::assertTrue($store->admit(Web::mention(), 1));
        self::assertFalse($store->admit(Web::mention('https://source.example/2', id: str_repeat('b', 32)), 1));
        self::assertSame(['lock '.$name.' 5', 'release '.$name, 'lock '.$name.' 5', 'release '.$name], $server->calls);
    }

    public function testALockGivenAsTextAdmitsTheMention(): void
    {
        self::assertTrue(new DbalMentionStore($this->server(new MySQLPlatform(), '1')->connection)->admit(Web::mention(), 1));
    }

    public function testAFailedAdmissionGivesTheLockBack(): void
    {
        $server = $this->server(new MySQLPlatform());
        $server->connection->executeStatement('DROP TABLE '.MentionTables::MENTIONS);

        try {
            new DbalMentionStore($server->connection)->admit(Web::mention(), 1);
            self::fail('The failure went unnoticed.');
        } catch (Exception) {
        }

        self::assertSame('release phil_webmention.'.substr(hash('sha256', 'site'), 0, 40), array_last($server->calls));
    }

    #[TestWith([0])]
    #[TestWith([null])]
    public function testALockNotGivenRefusesTheMention(?int $lock): void
    {
        $server = $this->server(new MySQLPlatform(), $lock);

        self::assertFalse(new DbalMentionStore($server->connection)->admit(Web::mention(), 1));
        self::assertSame(['lock phil_webmention.'.substr(hash('sha256', 'site'), 0, 40).' 5'], $server->calls);
        self::assertEquals(0, $server->connection->fetchOne('SELECT COUNT(*) FROM '.MentionTables::MENTIONS));
    }

    private function server(AbstractPlatform $platform, int|string|null $lock = 1): ServerOnSqlite
    {
        $server = new ServerOnSqlite($platform, $lock);

        foreach (MentionTables::configure(Schema::editor()->create(), new SQLitePlatform())->toSql(new SQLitePlatform()) as $sql) {
            $server->connection->executeStatement($sql);
        }

        return $server;
    }

    public function testTheTableIsAddedOnce(): void
    {
        $schema = MentionTables::configure(Schema::editor()->create(), new SQLitePlatform());

        self::assertSame($schema, MentionTables::configure($schema));

        $table = $schema->getTable(MentionTables::MENTIONS);
        self::assertSame(['id', 'pair_hash', 'target_hash', 'status', 'due', 'received_at', 'attempts', 'attempted_at', 'mention'], array_map(static fn (Column $column): string => $column->getObjectName()->toString(), $table->getColumns()));
        self::assertSame(IndexType::UNIQUE, $table->getIndex('uniq_phil_webmention_pair')->getType());
        self::assertSame(['target_hash', 'status'], $this->columns($table->getIndex('idx_phil_webmention_target')));
        self::assertSame(['due', 'received_at'], $this->columns($table->getIndex('idx_phil_webmention_due')));
        self::assertSame(['status', 'received_at'], $this->columns($table->getIndex('idx_phil_webmention_status')));
        self::assertSame(32, $table->getColumn('id')->getLength());
        self::assertEquals(0, $table->getColumn('attempts')->getDefault());
        self::assertFalse($table->getColumn('attempted_at')->getNotnull());
        self::assertSame(64, $table->getColumn('pair_hash')->getLength());
        self::assertSame(64, $table->getColumn('target_hash')->getLength());
        self::assertSame(16, $table->getColumn('status')->getLength());
        self::assertNull($table->getColumn('id')->getCollation());
    }

    /**
     * @return list<string>
     */
    private function columns(Index $index): array
    {
        return array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns());
    }

    public function testMySqlComparesTheTextColumnsByteByByte(): void
    {
        $table = MentionTables::configure(Schema::editor()->create(), new MySQLPlatform())->getTable(MentionTables::MENTIONS);

        foreach (['id', 'pair_hash', 'target_hash', 'status'] as $column) {
            self::assertSame('utf8mb4_bin', $table->getColumn($column)->getCollation());
            self::assertSame('utf8mb4', $table->getColumn($column)->getCharset());
        }
    }
}
