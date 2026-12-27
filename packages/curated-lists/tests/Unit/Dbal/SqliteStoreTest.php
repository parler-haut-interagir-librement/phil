<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit\Dbal;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedLists\Tests\Unit\Fixture\StatementLog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

/**
 * The store on SQLite in memory: the contract, its tables, the rows it locks, and rows it did not write.
 */
#[CoversClass(DbalCuratedListsStore::class)]
final class SqliteStoreTest extends DbalStoreTestCase
{
    private const string LOOSE_LISTS = 'CREATE TABLE phil_curated_list (id, owner_id, title, description, access, ranked, created_at, updated_at)';

    private const string LOOSE_ENTRIES = 'CREATE TABLE phil_curated_list_entry (id, list_id, item_type, item_id, note, added_by, added_at, updated_at, position TEXT, note_by)';

    #[Override]
    protected function url(): string
    {
        return 'sqlite:///:memory:';
    }

    public function testTheTablesAreKeyedForTheirReads(): void
    {
        $schema = $this->connection()->createSchemaManager()->introspectSchema();

        self::assertSame(['id'], $this->primaryKey($schema, 'phil_curated_list'));
        self::assertSame(['owner_id', 'created_at'], $this->index($schema, 'phil_curated_list', 'phil_curated_list_by_owner'));
        self::assertSame(['id', 'owner_id', 'title', 'description', 'access', 'ranked', 'created_at', 'updated_at'], $this->columns($schema, 'phil_curated_list'));
        $lists = $schema->getTable('phil_curated_list');
        self::assertSame(26, $lists->getColumn('id')->getLength());
        self::assertSame(191, $lists->getColumn('owner_id')->getLength());
        self::assertSame(100, $lists->getColumn('title')->getLength());
        self::assertSame(1000, $lists->getColumn('description')->getLength());
        self::assertSame(16, $lists->getColumn('access')->getLength());

        self::assertSame(['list_id', 'member_id'], $this->primaryKey($schema, 'phil_curated_list_collaborator'));
        self::assertSame(['member_id'], $this->index($schema, 'phil_curated_list_collaborator', 'phil_curated_list_collaborator_by_member'));
        self::assertSame(['list_id', 'member_id', 'position', 'invited_at'], $this->columns($schema, 'phil_curated_list_collaborator'));
        self::assertFalse($schema->getTable('phil_curated_list_collaborator')->getColumn('invited_at')->getNotnull());

        $entries = $schema->getTable('phil_curated_list_entry');
        self::assertSame(['id'], $this->primaryKey($schema, 'phil_curated_list_entry'));
        self::assertSame(['list_id', 'item_type', 'item_id'], $this->index($schema, 'phil_curated_list_entry', 'phil_curated_list_entry_by_list_item'));
        self::assertSame($entries->getIndex('phil_curated_list_entry_by_list_item')->getType(), IndexType::UNIQUE);
        self::assertSame(['list_id', 'position'], $this->index($schema, 'phil_curated_list_entry', 'phil_curated_list_entry_by_position'));
        self::assertSame(['item_type', 'item_id'], $this->index($schema, 'phil_curated_list_entry', 'phil_curated_list_entry_by_item'));
        self::assertSame(['added_by'], $this->index($schema, 'phil_curated_list_entry', 'phil_curated_list_entry_by_adder'));
        self::assertSame(['id', 'list_id', 'item_type', 'item_id', 'note', 'added_by', 'added_at', 'updated_at', 'position', 'note_by'], $this->columns($schema, 'phil_curated_list_entry'));
        self::assertSame([191, false], [$entries->getColumn('note_by')->getLength(), $entries->getColumn('note_by')->getNotnull()]);
        self::assertSame(32, $entries->getColumn('item_type')->getLength());
        self::assertSame(191, $entries->getColumn('item_id')->getLength());
        self::assertSame(1000, $entries->getColumn('note')->getLength());

        self::assertSame(['owner_id'], $this->primaryKey($schema, 'phil_curated_list_owner'));
    }

    public function testTheUniqueKeyRefusesAnItemTwiceOnAList(): void
    {
        $this->list('L1', 'ada');
        $this->entry('E1', 'L1', '1');

        $this->expectException(UniqueConstraintViolationException::class);

        $this->connection()->insert('phil_curated_list_entry', ['id' => 'E2', 'list_id' => 'L1', 'item_type' => 'game', 'item_id' => '1', 'note' => '', 'added_by' => 'ada', 'added_at' => '2026-12-04 10:00:00', 'updated_at' => '2026-12-04 10:00:00', 'position' => 2]);
    }

    public function testTheTablesCanBeNamedAndATableAlreadyThereIsKept(): void
    {
        $store = new DbalCuratedListsStore($this->connection(), 'my_list');
        $schema = $store->configureSchema(Schema::editor()->create());

        foreach (['my_list', 'my_list_collaborator', 'my_list_entry', 'my_list_owner'] as $table) {
            self::assertTrue($schema->hasTable($table));
        }

        self::assertTrue($schema->getTable('my_list')->hasIndex('my_list_by_owner'));
        self::assertSame($schema, $store->configureSchema($schema));

        $partial = $schema->edit()->dropTableByUnquotedName('my_list_entry')->create();
        $completed = $store->configureSchema($partial);

        self::assertNotSame($partial, $completed);
        self::assertTrue($completed->hasTable('my_list_entry'));

        foreach ($schema->toSql($this->connection()->getDatabasePlatform()) as $statement) {
            $this->connection()->executeStatement($statement);
        }

        $store->add($this->list('L1', 'ada')->withCollaborators([], $this->at()), 200);
        $store->invite('L1', 'bob', 20, $this->at());
        $store->acceptInvitation('L1', 'bob', $this->at());
        $store->addEntry(new Entry('E1', 'L1', new ItemRef('game', '1'), '', 'ada', $this->at(), $this->at()), 1000);

        self::assertSame(['bob'], $store->find('L1')?->collaborators);
        self::assertSame(1, $store->countEntries('L1'));
        self::assertSame(1, $this->connection()->fetchOne('SELECT COUNT(*) FROM my_list_owner'));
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
        $this->expectExceptionObject(InvalidCuratedList::because('A table name is up to 40 lowercase letters, digits or "_", not starting with a digit.'));

        new DbalCuratedListsStore($this->connection(), $name);
    }

    public function testTheLongestTableNameIsTaken(): void
    {
        $schema = new DbalCuratedListsStore($this->connection(), '_'.str_repeat('l', 38).'1')->configureSchema(Schema::editor()->create());

        self::assertTrue($schema->hasTable('_'.str_repeat('l', 38).'1_collaborator'));
    }

    public function testAnOwnersFirstListWritesTheRowItsListsWaitOn(): void
    {
        $log = new StatementLog();
        $store = new DbalCuratedListsStore($this->logged($log));

        $store->add($this->list('L1', 'bob'), 200);

        self::assertSame([
            'SELECT owner_id FROM phil_curated_list_owner WHERE owner_id = ? -- FOR UPDATE',
            'INSERT INTO phil_curated_list_owner',
            'SELECT owner_id FROM phil_curated_list_owner WHERE owner_id = ? -- FOR UPDATE',
            'SELECT COUNT(*) FROM phil_curated_list WHERE owner_id = ?',
            'INSERT INTO phil_curated_list',
        ], $this->heads($log->take()));

        $store->add($this->list('L2', 'bob'), 200);

        self::assertSame([
            'SELECT owner_id FROM phil_curated_list_owner WHERE owner_id = ? -- FOR UPDATE',
            'SELECT COUNT(*) FROM phil_curated_list WHERE owner_id = ?',
            'INSERT INTO phil_curated_list',
        ], $this->heads($log->take()));
    }

    public function testAnOwnersRowWrittenByAnotherRequestFirstIsWaitedOn(): void
    {
        // A second unique key refuses the row, as the primary key would if another request had just written it.
        $this->connection()->executeStatement('DROP TABLE phil_curated_list_owner');
        $this->connection()->executeStatement('CREATE TABLE phil_curated_list_owner (owner_id TEXT PRIMARY KEY, one INTEGER DEFAULT 1 UNIQUE)');
        $this->connection()->insert('phil_curated_list_owner', ['owner_id' => 'bob']);

        $this->list('L1', 'ada', 1);

        self::assertNotNull($this->store()->find('L1'));
        self::assertSame(['bob'], $this->connection()->fetchFirstColumn('SELECT owner_id FROM phil_curated_list_owner'));
    }

    public function testCollaboratorsAndEntriesAreAddedUnderTheLockOfTheirList(): void
    {
        $log = new StatementLog();
        $store = new DbalCuratedListsStore($this->logged($log));
        $store->add($this->list('L1', 'bob'), 200);

        $log->take();

        $store->invite('L1', 'cy', 20, $this->at());
        self::assertSame([
            'SELECT id FROM phil_curated_list WHERE id = ? -- FOR UPDATE',
            'SELECT member_id FROM phil_curated_list_collaborator WHERE list_id = ? AND member_id = ?',
            'SELECT COUNT(*) FROM phil_curated_list_collaborator WHERE list_id = ?',
            'SELECT COALESCE(MAX(position), 0) FROM phil_curated_list_collaborator WHERE list_id = ?',
            'INSERT INTO phil_curated_list_collaborator',
        ], $this->heads($log->take()));

        $store->acceptInvitation('L1', 'cy', $this->at());

        self::assertSame([
            'SELECT id FROM phil_curated_list WHERE id = ? -- FOR UPDATE',
            'SELECT COALESCE(MAX(position), 0) FROM phil_curated_list_collaborator WHERE list_id = ?',
            'UPDATE phil_curated_list_collaborator SET invited_at = NULL, position = ? WHERE list_id = ? AND member_id = ? AND invited_at IS NOT NULL',
            'UPDATE phil_curated_list SET updated_at = ? WHERE id = ?',
        ], $this->heads($log->take()));

        $store->addEntry(new Entry('E1', 'L1', new ItemRef('game', '1'), '', 'bob', $this->at(), $this->at()), 1000);

        self::assertSame([
            'SELECT id FROM phil_curated_list WHERE id = ? -- FOR UPDATE',
            'SELECT id, list_id, item_type, item_id, note, note_by, added_by, added_at, updated_at FROM phil_curated_list_entry WHERE list_id = ? AND item_type = ? AND item_id = ? ORDER BY position',
            'SELECT COUNT(*) FROM phil_curated_list_entry WHERE list_id = ?',
            'SELECT COALESCE(MAX(position), 0) FROM phil_curated_list_entry WHERE list_id = ?',
            'INSERT INTO phil_curated_list_entry',
        ], $this->heads($log->take()));
    }

    public function testAListIsDeletedAndReorderedUnderItsLock(): void
    {
        $log = new StatementLog();
        $store = new DbalCuratedListsStore($this->logged($log));
        $store->add($this->list('L1', 'bob'), 200);

        $log->take();

        $store->reorder('L1', []);

        self::assertSame([
            'SELECT id FROM phil_curated_list WHERE id = ? -- FOR UPDATE',
            'SELECT id FROM phil_curated_list_entry WHERE list_id = ? ORDER BY position',
        ], $this->heads($log->take()));

        $store->delete('L1');

        self::assertSame([
            'SELECT id FROM phil_curated_list WHERE id = ? -- FOR UPDATE',
            'DELETE FROM phil_curated_list_entry WHERE list_id = ?',
            'DELETE FROM phil_curated_list_collaborator WHERE list_id = ?',
            'DELETE FROM phil_curated_list WHERE id = ?',
        ], $this->heads($log->take()));
    }

    public function testAListThatIsNotRankedIsWrittenAsFalse(): void
    {
        $list = $this->list('L1', 'ada');

        self::assertEquals(0, $this->connection()->fetchOne('SELECT ranked FROM phil_curated_list'));

        $this->store()->update($list->withDefinition(new ListDefinition('Renamed'), $this->at('11:00')));

        self::assertEquals(0, $this->connection()->fetchOne('SELECT ranked FROM phil_curated_list'));
    }

    public function testCollaboratorsTakeTheNextPlaceAndLeaveWithTheirList(): void
    {
        $this->list('L1', 'ada');
        $this->store()->invite('L1', 'bob', 20, $this->at());
        $this->store()->acceptInvitation('L1', 'bob', $this->at());
        $this->store()->invite('L1', 'cy', 20, $this->at());
        $this->store()->acceptInvitation('L1', 'cy', $this->at());

        $this->store()->invite('L1', 'dee', 20, $this->at('11:00'));

        self::assertEquals([['bob', null], ['cy', null], ['dee', '2026-12-04 11:00:00']], $this->connection()->fetchAllNumeric('SELECT member_id, invited_at FROM phil_curated_list_collaborator ORDER BY position'));
        self::assertEquals([2, 4, 5], $this->connection()->fetchFirstColumn('SELECT position FROM phil_curated_list_collaborator ORDER BY position'));

        $this->store()->delete('L1');

        self::assertEquals(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM phil_curated_list_collaborator'));
    }

    public function testAnEntryIdentifierThatIsNotTextIsRefusedWhenReordering(): void
    {
        $this->list('L1', 'ada');
        $this->connection()->executeStatement('DROP TABLE phil_curated_list_entry');
        $this->connection()->executeStatement(self::LOOSE_ENTRIES);
        $this->connection()->insert('phil_curated_list_entry', ['id' => 5, 'list_id' => 'L1', 'item_type' => 'game', 'item_id' => '1', 'note' => '', 'added_by' => 'ada', 'added_at' => '2026-12-04 10:00:00', 'updated_at' => '2026-12-04 10:00:00', 'position' => 1], ['id' => ParameterType::INTEGER]);

        $this->expectExceptionObject(new UnexpectedValueException('A text column of a stored list is not text.'));

        $this->store()->reorder('L1', []);
    }

    public function testAMemberForgottenLeavesNoOwnersRow(): void
    {
        $this->list('L1', 'ada');
        $this->list('L2', 'bob');

        $this->store()->forget('ada');

        self::assertSame(['bob'], $this->connection()->fetchFirstColumn('SELECT owner_id FROM phil_curated_list_owner'));
    }

    public function testPlacesReadAsTextAreWhole(): void
    {
        $this->list('L1', 'ada');
        $this->connection()->executeStatement('DROP TABLE phil_curated_list_entry');
        $this->connection()->executeStatement(self::LOOSE_ENTRIES);
        $this->connection()->insert('phil_curated_list_entry', ['id' => 'E1', 'list_id' => 'L1', 'item_type' => 'game', 'item_id' => '1', 'note' => '', 'added_by' => 'ada', 'added_at' => '2026-12-04 10:00:00', 'updated_at' => '2026-12-04 10:00:00', 'position' => '7']);

        $this->entry('E2', 'L1', '2');

        self::assertSame(['E1', 'E2'], array_map(static fn (Entry $entry): string => $entry->id, $this->store()->entriesOf('L1')));
        self::assertSame('8', $this->connection()->fetchOne("SELECT position FROM phil_curated_list_entry WHERE id = 'E2'"));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function places(): iterable
    {
        yield 'a word' => ['seven'];
        yield 'a new line after' => ["7\n"];
        yield 'negative' => ['-7'];
    }

    #[DataProvider('places')]
    public function testAPlaceThatIsNotAWholeNumberIsRefused(mixed $place): void
    {
        $this->list('L1', 'ada');
        $this->connection()->executeStatement('DROP TABLE phil_curated_list_entry');
        $this->connection()->executeStatement(self::LOOSE_ENTRIES);
        $this->connection()->insert('phil_curated_list_entry', ['id' => 'E1', 'list_id' => 'L1', 'item_type' => 'game', 'item_id' => '1', 'note' => '', 'added_by' => 'ada', 'added_at' => '2026-12-04 10:00:00', 'updated_at' => '2026-12-04 10:00:00', 'position' => $place]);

        $this->expectExceptionObject(new UnexpectedValueException('A count of a stored list is not a whole number.'));

        $this->entry('E2', 'L1', '2');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function corruptLists(): iterable
    {
        yield 'an unknown access' => [['access' => 'public'], 'The access of a stored list is unknown.'];
        yield 'a title not text' => [['title' => null], 'A text column of a stored list is not text.'];
        yield 'no instant' => [['created_at' => null], 'An instant of a stored list is not one.'];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('corruptLists')]
    public function testAListRowOfTheWrongTypeIsRefused(array $values, string $message): void
    {
        $this->connection()->executeStatement('DROP TABLE phil_curated_list');
        $this->connection()->executeStatement(self::LOOSE_LISTS);
        $this->connection()->insert('phil_curated_list', [...[
            'id' => 'L1',
            'owner_id' => 'ada',
            'title' => 'Picks',
            'description' => '',
            'access' => 'private',
            'ranked' => 0,
            'created_at' => '2026-12-04 10:00:00',
            'updated_at' => '2026-12-04 10:00:00',
        ], ...$values]);

        $this->expectExceptionObject(new UnexpectedValueException($message));

        $this->store()->find('L1');
    }

    public function testACollaboratorThatIsNotTextIsRefused(): void
    {
        $this->list('L1', 'ada');
        $this->connection()->executeStatement('DROP TABLE phil_curated_list_collaborator');
        $this->connection()->executeStatement('CREATE TABLE phil_curated_list_collaborator (list_id TEXT, member_id NUMERIC, position INTEGER, invited_at TEXT)');
        $this->connection()->insert('phil_curated_list_collaborator', ['list_id' => 'L1', 'member_id' => 5, 'position' => 1]);

        $this->expectExceptionObject(new UnexpectedValueException('A text column of a stored list is not text.'));

        $this->store()->find('L1');
    }

    public function testAnEntryRowOfTheWrongTypeIsRefused(): void
    {
        $this->list('L1', 'ada');
        $this->connection()->executeStatement('DROP TABLE phil_curated_list_entry');
        $this->connection()->executeStatement(self::LOOSE_ENTRIES);
        $this->connection()->insert('phil_curated_list_entry', ['id' => 'E1', 'list_id' => 'L1', 'item_type' => 'game', 'item_id' => '1', 'note' => '', 'added_by' => 'ada', 'added_at' => null, 'updated_at' => '2026-12-04 10:00:00', 'position' => 1]);

        $this->expectExceptionObject(new UnexpectedValueException('An instant of a stored list is not one.'));

        $this->store()->entriesOf('L1');
    }

    public function testARankedListIsReadAsOne(): void
    {
        $this->connection()->executeStatement('DROP TABLE phil_curated_list');
        $this->connection()->executeStatement(self::LOOSE_LISTS);
        $this->connection()->insert('phil_curated_list', [
            'id' => 'L1',
            'owner_id' => 'ada',
            'title' => 'Picks',
            'description' => '',
            'access' => 'closed',
            'ranked' => '1',
            'created_at' => '2026-12-04 10:00:00',
            'updated_at' => '2026-12-04 11:00:00',
        ]);

        $list = $this->store()->find('L1');

        self::assertTrue($list?->definition->ranked);
        self::assertSame('2026-12-04T11:00:00+00:00', $list->updatedAt->format(\DATE_ATOM));
    }

    private function logged(StatementLog $log): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], new Configuration()->setMiddlewares([$log]));

        foreach (new DbalCuratedListsStore($connection)->configureSchema(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $statement) {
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
