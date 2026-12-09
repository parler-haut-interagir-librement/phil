<?php

declare(strict_types=1);

namespace Phil\UserLists\Tests\Unit\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\UserLists\Dbal\DbalUserListsStore;
use Phil\UserLists\Exception\InvalidUserList;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\Tests\Unit\Fixture\StatementLog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

/**
 * The store on SQLite in memory: the contract, its tables, the rows it locks, and rows it did not write.
 */
#[CoversClass(DbalUserListsStore::class)]
final class SqliteStoreTest extends DbalStoreTestCase
{
    private const string LOOSE_LISTS = 'CREATE TABLE phil_user_list (id, owner_id, title, description, visibility, is_exclusive, replies_policy, created_at, updated_at)';

    #[Override]
    protected function url(): string
    {
        return 'sqlite:///:memory:';
    }

    public function testTheTablesAreKeyedForTheirReads(): void
    {
        $schema = $this->connection()->createSchemaManager()->introspectSchema();

        $lists = $schema->getTable('phil_user_list');
        self::assertSame(['id'], $this->primaryKey($schema, 'phil_user_list'));
        self::assertSame(['owner_id', 'created_at'], $this->index($schema, 'phil_user_list', 'phil_user_list_by_owner'));
        self::assertSame(['id', 'owner_id', 'title', 'description', 'visibility', 'is_exclusive', 'replies_policy', 'created_at', 'updated_at'], $this->columns($schema, 'phil_user_list'));
        self::assertSame(26, $lists->getColumn('id')->getLength());
        self::assertSame(191, $lists->getColumn('owner_id')->getLength());
        self::assertSame(100, $lists->getColumn('title')->getLength());
        self::assertSame(500, $lists->getColumn('description')->getLength());
        self::assertSame(16, $lists->getColumn('visibility')->getLength());
        self::assertSame(16, $lists->getColumn('replies_policy')->getLength());

        $members = $schema->getTable('phil_user_list_member');
        self::assertSame(['list_id', 'member_id'], $this->primaryKey($schema, 'phil_user_list_member'));
        self::assertSame(['member_id'], $this->index($schema, 'phil_user_list_member', 'phil_user_list_member_by_member'));
        self::assertSame(['list_id', 'position'], $this->index($schema, 'phil_user_list_member', 'phil_user_list_member_by_position'));
        self::assertSame(['list_id', 'member_id', 'position'], $this->columns($schema, 'phil_user_list_member'));
        self::assertSame(191, $members->getColumn('member_id')->getLength());

        self::assertSame(['owner_id'], $this->primaryKey($schema, 'phil_user_list_owner'));
        self::assertSame(['owner_id'], $this->columns($schema, 'phil_user_list_owner'));
    }

    public function testTheTablesCanBeNamedAndATableAlreadyThereIsKept(): void
    {
        $store = new DbalUserListsStore($this->connection(), 'my_list');
        $schema = $store->configureSchema(Schema::editor()->create());

        self::assertTrue($schema->hasTable('my_list'));
        self::assertTrue($schema->hasTable('my_list_member'));
        self::assertTrue($schema->hasTable('my_list_owner'));
        self::assertTrue($schema->getTable('my_list')->hasIndex('my_list_by_owner'));
        self::assertSame($schema, $store->configureSchema($schema));

        $partial = $schema->edit()->dropTableByUnquotedName('my_list_owner')->create();
        $completed = $store->configureSchema($partial);

        self::assertNotSame($partial, $completed);
        self::assertTrue($completed->hasTable('my_list_owner'));
        self::assertSame($partial->getTable('my_list'), $completed->getTable('my_list'));

        foreach ($schema->toSql($this->connection()->getDatabasePlatform()) as $statement) {
            $this->connection()->executeStatement($statement);
        }

        $store->add($this->list('L1', 'ada'), 100);
        $store->addMembers('L1', ['bob'], 100);

        self::assertSame(['bob'], $store->membersOf('L1'));
        self::assertNull(new DbalUserListsStore($this->connection())->find('L1'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTableNames(): iterable
    {
        yield 'empty' => [''];
        yield 'a digit first' => ['1list'];
        yield 'capitals' => ['List'];
        yield 'a statement' => ['list; DROP TABLE x'];
        yield 'a new line after' => ["list\n"];
        yield 'too long' => [str_repeat('l', 41)];
    }

    #[DataProvider('invalidTableNames')]
    public function testATableNameIsChecked(string $name): void
    {
        $this->expectExceptionObject(InvalidUserList::because('A table name is up to 40 lowercase letters, digits or "_", not starting with a digit.'));

        new DbalUserListsStore($this->connection(), $name);
    }

    public function testTheLongestTableNameIsTaken(): void
    {
        $schema = new DbalUserListsStore($this->connection(), '_'.str_repeat('l', 38).'1')->configureSchema(Schema::editor()->create());

        self::assertTrue($schema->hasTable('_'.str_repeat('l', 38).'1_member'));
    }

    public function testAnOwnersFirstListWritesTheRowItsListsWaitOn(): void
    {
        $log = new StatementLog();
        $store = new DbalUserListsStore($this->logged($log));

        $store->add($this->list('L1', 'ada'), 100);

        $first = $log->take();

        self::assertSame([
            'SELECT owner_id FROM phil_user_list_owner WHERE owner_id = ? -- FOR UPDATE',
            'INSERT INTO phil_user_list_owner',
            'SELECT owner_id FROM phil_user_list_owner WHERE owner_id = ? -- FOR UPDATE',
            'SELECT COUNT(*) FROM phil_user_list WHERE owner_id = ?',
            'INSERT INTO phil_user_list',
        ], $this->heads($first));

        $store->add($this->list('L2', 'ada'), 100);

        self::assertSame([
            'SELECT owner_id FROM phil_user_list_owner WHERE owner_id = ? -- FOR UPDATE',
            'SELECT COUNT(*) FROM phil_user_list WHERE owner_id = ?',
            'INSERT INTO phil_user_list',
        ], $this->heads($log->take()));
    }

    public function testAnOwnersRowWrittenByAnotherRequestFirstIsWaitedOn(): void
    {
        // A second unique key refuses the row, as the primary key would if another request had just written it.
        $this->connection()->executeStatement('DROP TABLE phil_user_list_owner');
        $this->connection()->executeStatement('CREATE TABLE phil_user_list_owner (owner_id TEXT PRIMARY KEY, one INTEGER DEFAULT 1 UNIQUE)');
        $this->connection()->insert('phil_user_list_owner', ['owner_id' => 'bob']);
        $store = $this->store();

        $store->add($this->list('L1', 'ada'), 1);

        self::assertNotNull($store->find('L1'));
        self::assertSame(['bob'], $this->connection()->fetchFirstColumn('SELECT owner_id FROM phil_user_list_owner'));
    }

    public function testMembersAreAddedUnderTheLockOfTheirList(): void
    {
        $log = new StatementLog();
        $store = new DbalUserListsStore($this->logged($log));
        $store->add($this->list('L1', 'ada'), 100);

        $log->take();

        $store->addMembers('L1', ['bob'], 100);

        self::assertSame([
            'SELECT id FROM phil_user_list WHERE id = ? -- FOR UPDATE',
            'SELECT member_id FROM phil_user_list_member WHERE list_id = ? AND member_id IN (?)',
            'SELECT COUNT(*) FROM phil_user_list_member WHERE list_id = ?',
            'SELECT COALESCE(MAX(position), 0) FROM phil_user_list_member WHERE list_id = ?',
            'INSERT INTO phil_user_list_member',
        ], $this->heads($log->take()));
    }

    public function testAListIsDeletedUnderItsLock(): void
    {
        $log = new StatementLog();
        $store = new DbalUserListsStore($this->logged($log));
        $store->add($this->list('L1', 'ada'), 100);

        $log->take();

        $store->delete('L1');

        self::assertSame([
            'SELECT id FROM phil_user_list WHERE id = ? -- FOR UPDATE',
            'DELETE FROM phil_user_list_member WHERE list_id = ?',
            'DELETE FROM phil_user_list WHERE id = ?',
        ], $this->heads($log->take()));
    }

    public function testAListThatIsNotExclusiveIsWrittenAsFalse(): void
    {
        $list = $this->list('L1', 'ada');
        $this->store()->add($list, 100);

        self::assertEquals(0, $this->connection()->fetchOne('SELECT is_exclusive FROM phil_user_list'));

        $this->store()->update($list->withDefinition(new ListDefinition('Renamed'), new DateTimeImmutable('2026-12-05 08:30:00 UTC')));

        self::assertEquals(0, $this->connection()->fetchOne('SELECT is_exclusive FROM phil_user_list'));
    }

    public function testNothingToLookForAsksNothingOfTheDatabase(): void
    {
        $log = new StatementLog();
        $store = new DbalUserListsStore($this->logged($log));
        $log->take();

        self::assertSame([], $store->membersAmong('L1', []));
        self::assertSame([], $store->countMembers([]));
        self::assertSame([], $store->membersOfLists([]));
        self::assertSame([], $log->take());
    }

    public function testAMemberForgottenLeavesNoOwnersRow(): void
    {
        $store = $this->store();
        $store->add($this->list('L1', 'ada'), 100);
        $store->add($this->list('L2', 'bob'), 100);

        $store->forget('ada');

        self::assertSame(['bob'], $this->connection()->fetchFirstColumn('SELECT owner_id FROM phil_user_list_owner'));
    }

    public function testPlacesReadAsTextAreWhole(): void
    {
        $store = $this->store();
        $store->add($this->list('L1', 'ada'), 100);
        $this->connection()->executeStatement('DROP TABLE phil_user_list_member');
        $this->connection()->executeStatement('CREATE TABLE phil_user_list_member (list_id TEXT, member_id TEXT, position TEXT)');
        $this->connection()->insert('phil_user_list_member', ['list_id' => 'L1', 'member_id' => 'bob', 'position' => '1']);

        $store->addMembers('L1', ['carol'], 100);

        self::assertSame(['bob', 'carol'], $store->membersOf('L1'));
        self::assertSame('2', $this->connection()->fetchOne("SELECT position FROM phil_user_list_member WHERE member_id = 'carol'"));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function places(): iterable
    {
        yield 'a word' => ['nine'];
        yield 'a new line after' => ["9\n"];
        yield 'negative' => ['-9'];
    }

    #[DataProvider('places')]
    public function testAPlaceThatIsNotAWholeNumberIsRefused(mixed $place): void
    {
        $store = $this->store();
        $store->add($this->list('L1', 'ada'), 100);
        $this->connection()->executeStatement('DROP TABLE phil_user_list_member');
        $this->connection()->executeStatement('CREATE TABLE phil_user_list_member (list_id TEXT, member_id TEXT, position TEXT)');
        $this->connection()->insert('phil_user_list_member', ['list_id' => 'L1', 'member_id' => 'bob', 'position' => $place]);

        $this->expectExceptionObject(new UnexpectedValueException('A count of stored lists is not a whole number.'));

        $store->addMembers('L1', ['carol'], 100);
    }

    public function testAMemberThatIsNotTextIsRefused(): void
    {
        $this->connection()->executeStatement('DROP TABLE phil_user_list_member');
        $this->connection()->executeStatement('CREATE TABLE phil_user_list_member (list_id TEXT, member_id NUMERIC, position INTEGER)');
        $this->connection()->insert('phil_user_list_member', ['list_id' => 'L1', 'member_id' => 5, 'position' => 1]);

        $this->expectExceptionObject(new UnexpectedValueException('A text column of a stored list is not text.'));

        $this->store()->membersOf('L1');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function corruptLists(): iterable
    {
        yield 'an unknown visibility' => [['visibility' => 'public'], 'The visibility of a stored list is unknown.'];
        yield 'an unknown replies policy' => [['replies_policy' => 'all'], 'The replies policy of a stored list is unknown.'];
        yield 'a title not text' => [['title' => null], 'A text column of a stored list is not text.'];
        yield 'no instant' => [['updated_at' => null], 'An instant of a stored list is not one.'];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('corruptLists')]
    public function testAListRowOfTheWrongTypeIsRefused(array $values, string $message): void
    {
        $this->connection()->executeStatement('DROP TABLE phil_user_list');
        $this->connection()->executeStatement(self::LOOSE_LISTS);
        $this->connection()->insert('phil_user_list', [...[
            'id' => 'L1',
            'owner_id' => 'ada',
            'title' => 'Players',
            'description' => '',
            'visibility' => 'private',
            'is_exclusive' => 0,
            'replies_policy' => 'list',
            'created_at' => '2026-12-04 10:00:00',
            'updated_at' => '2026-12-04 10:00:00',
        ], ...$values]);

        $this->expectExceptionObject(new UnexpectedValueException($message));

        $this->store()->find('L1');
    }

    public function testAnExclusiveListIsReadAsOne(): void
    {
        $this->connection()->executeStatement('DROP TABLE phil_user_list');
        $this->connection()->executeStatement(self::LOOSE_LISTS);
        $this->connection()->insert('phil_user_list', [
            'id' => 'L1',
            'owner_id' => 'ada',
            'title' => 'Players',
            'description' => '',
            'visibility' => 'shared',
            'is_exclusive' => '1',
            'replies_policy' => 'followed',
            'created_at' => '2026-12-04 10:00:00',
            'updated_at' => '2026-12-04 11:00:00',
        ]);

        $list = $this->store()->find('L1');

        self::assertTrue($list?->definition->exclusive);
        self::assertSame('2026-12-04T11:00:00+00:00', $list->updatedAt->format(\DATE_ATOM));
    }

    private function logged(StatementLog $log): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], new Configuration()->setMiddlewares([$log]));

        foreach (new DbalUserListsStore($connection)->configureSchema(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $statement) {
            $connection->executeStatement($statement);
        }

        $log->take();

        return $connection;
    }

    /**
     * The statements, each cut before its values, without the savepoints.
     *
     * @param list<string> $statements
     *
     * @return list<string>
     */
    private function heads(array $statements): array
    {
        $heads = [];

        foreach ($statements as $statement) {
            if (1 !== preg_match('/^(SAVEPOINT|RELEASE|ROLLBACK)/', $statement)) {
                $heads[] = preg_replace('/^(INSERT INTO \w+) .*$/s', '$1', $statement) ?? $statement;
            }
        }

        return $heads;
    }

    /**
     * @return list<string>
     */
    private function primaryKey(Schema $schema, string $table): array
    {
        return array_map(static fn (UnqualifiedName $name): string => $name->toString(), $schema->getTable($table)->getPrimaryKeyConstraint()?->getColumnNames() ?? []);
    }

    /**
     * @return list<string>
     */
    private function index(Schema $schema, string $table, string $index): array
    {
        return array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $schema->getTable($table)->getIndex($index)->getIndexedColumns());
    }

    /**
     * @return list<string>
     */
    private function columns(Schema $schema, string $table): array
    {
        return array_map(static fn (Column $column): string => $column->getObjectName()->toString(), $schema->getTable($table)->getColumns());
    }
}
