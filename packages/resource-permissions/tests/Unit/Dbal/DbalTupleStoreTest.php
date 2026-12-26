<?php

declare(strict_types=1);

namespace Phil\ResourcePermissions\Tests\Unit\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Override;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Contract\TupleStore;
use Phil\ResourcePermissions\Dbal\DbalTupleStore;
use Phil\ResourcePermissions\Exception\InvalidRelation;
use Phil\ResourcePermissions\RelationTuple;
use Phil\ResourcePermissions\Subject;
use Phil\ResourcePermissions\Tests\Fixtures\FoldingTupleTable;
use Phil\ResourcePermissions\Tests\Fixtures\LegacyTupleTable;
use Phil\ResourcePermissions\Tests\Unit\TupleStoreTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The DBAL store on SQLite in memory; the same promises on MySQL and PostgreSQL are the integration suite's.
 */
#[CoversClass(DbalTupleStore::class)]
final class DbalTupleStoreTest extends TupleStoreTestCase
{
    private ?Connection $connection = null;

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
    }

    public function testTheSchemaHasTheTableItsKeyAndItsIndexes(): void
    {
        $store = new DbalTupleStore($this->connection(), $this->clock, 'acl');
        $schema = $store->configureSchema($this->connection()->createSchemaManager()->introspectSchema());
        $table = $schema->getTable('acl');

        $key = $table->getPrimaryKeyConstraint();
        self::assertNotNull($key);
        self::assertSame(['scope', 'object_kind', 'object_id', 'relation', 'subject_kind', 'subject_id', 'subject_relation'], $this->names($key->getColumnNames()));
        self::assertSame(['scope', 'subject_kind', 'subject_id', 'subject_relation', 'object_kind', 'relation'], $this->names($table->getIndex('acl_subject')->getIndexedColumns()));
        self::assertSame(['scope', 'expires_at'], $this->names($table->getIndex('acl_expires_at')->getIndexedColumns()));
        self::assertFalse($table->getColumn('expires_at')->getNotnull());
        self::assertTrue($table->getColumn('subject_id')->getNotnull());
        self::assertSame(255, $table->getColumn('object_id')->getLength());
        self::assertSame(64, $table->getColumn('relation')->getLength());
        self::assertSame($schema, $store->configureSchema($schema));
    }

    public function testTheSchemaUpdateCreatesAMissingTable(): void
    {
        $connection = $this->connection();
        $store = new DbalTupleStore($connection, $this->clock, 'acl');

        foreach ($store->schemaUpdate() as $statement) {
            $connection->executeStatement($statement);
        }

        self::assertSame([], $store->schemaUpdate());
        $store->update([], [$this->tuple('doc:1', 'viewer', 'member:ann')]);
        self::assertCount(1, $store->subjects(self::ref('doc:1'), 'viewer', 10));
    }

    public function testTheSchemaUpdateMovesTheRowsOfAnOlderTableToTheDefaultPartition(): void
    {
        $connection = $this->connection();
        LegacyTupleTable::create($connection);
        $store = new DbalTupleStore($connection, $this->clock, scope: $this->scope);
        $statements = $store->schemaUpdate();

        self::assertNotSame([], $statements);

        foreach ($statements as $statement) {
            $connection->executeStatement($statement);
        }

        self::assertSame([], $store->schemaUpdate());
        self::assertSame(['doc:Ann-é#viewer@member:ann'], self::keys($store->subjects(self::ref('doc:Ann-é'), 'viewer', 10)));

        $this->scope->partition = 'tenant-a';

        self::assertSame([], $store->subjects(self::ref('doc:Ann-é'), 'viewer', 10));
    }

    public function testATableThatFoldsCaseNeverAppliesATupleToAnotherResource(): void
    {
        $connection = $this->connection();
        FoldingTupleTable::create($connection);
        $store = new DbalTupleStore($connection, $this->clock, scope: $this->scope);
        $store->update([], [
            $this->tuple('doc:A', 'viewer', 'member:ann'),
            $this->tuple('doc:a', 'viewer', 'member:bob'),
            $this->tuple('doc:a', 'viewer', 'member:Cy'),
            $this->tuple('doc:0', 'viewer', 'member:Ann'),
            $this->tuple('doc:b', 'viewer', 'member:ANN'),
        ]);
        $this->scope->partition = 'Main';
        $store->update([], [$this->tuple('doc:z', 'viewer', 'member:zed')]);
        $this->scope->partition = '';

        self::assertSame(['doc:a#viewer@member:bob'], self::keys($store->matching(self::ref('doc:a'), ['viewer'], [Subject::fromString('member:ann'), Subject::fromString('member:bob')])));
        self::assertSame([], $store->matching(self::ref('doc:a'), ['viewer'], [Subject::fromString('member:cy')]));
        self::assertSame(['doc:a#viewer@member:bob', 'doc:a#viewer@member:Cy'], self::keys($store->subjects(self::ref('doc:a'), 'viewer', 10)));
        self::assertSame(['doc:A#viewer@member:ann'], self::keys($store->objects('doc', 'viewer', Subject::fromString('member:ann'), 10)));

        $this->scope->partition = 'main';
        $store->update([], [$this->tuple('doc:z', 'viewer', 'member:zoe')]);

        self::assertSame(['doc:z#viewer@member:zoe'], self::keys($store->subjects(self::ref('doc:z'), 'viewer', 10)));

        $this->scope->partition = 'Main';

        self::assertSame(['doc:z#viewer@member:zed'], self::keys($store->subjects(self::ref('doc:z'), 'viewer', 10)));
    }

    public function testATableNameAgainstTheRulesIsRefused(): void
    {
        $this->expectException(InvalidRelation::class);

        new DbalTupleStore($this->connection(), $this->clock, 'acl; DROP TABLE x');
    }

    public function testATableNameMayHoldDigitsAndUnderscores(): void
    {
        $store = new DbalTupleStore($this->connection(), $this->clock, '_acl_2');

        self::assertTrue($store->configureSchema($this->connection()->createSchemaManager()->introspectSchema())->hasTable('_acl_2'));
    }

    public function testAMatchOfTooManySubjectsIsRefused(): void
    {
        $subjects = array_map(static fn (int $i): Subject => Subject::of(ResourceReference::of('member', (string) $i)), range(1, DbalTupleStore::MAX_MATCHING + 1));

        $this->expectException(InvalidRelation::class);

        $this->store()->matching(ResourceReference::of('doc', '1'), ['viewer'], $subjects);
    }

    public function testAMatchOfTooManyRelationsIsRefused(): void
    {
        $relations = array_map(static fn (int $i): string => 'r'.$i, range(1, DbalTupleStore::MAX_MATCHING + 1));

        $this->expectException(InvalidRelation::class);

        $this->store()->matching(ResourceReference::of('doc', '1'), $relations, [Subject::fromString('member:a')]);
    }

    public function testAMatchOfTheMostSubjectsIsRead(): void
    {
        $subjects = array_map(static fn (int $i): Subject => Subject::of(ResourceReference::of('member', (string) $i)), range(1, DbalTupleStore::MAX_MATCHING));
        $relations = array_map(static fn (int $i): string => 'r'.$i, range(1, DbalTupleStore::MAX_MATCHING));
        $store = $this->store();
        $store->update([], [new RelationTuple(ResourceReference::of('doc', '1'), 'r256', $subjects[255])]);

        self::assertCount(1, $store->matching(ResourceReference::of('doc', '1'), $relations, $subjects));
    }

    public function testAReplacementHoldsTheObjectBeforeItClearsAnything(): void
    {
        $store = $this->store();
        $store->update([], [$this->tuple('doc:1', 'viewer', 'member:ann')]);

        $connection = $this->connection();
        $connection->executeStatement('CREATE TABLE held (scope TEXT, kind TEXT, id TEXT, tuples INTEGER)');
        $connection->executeStatement(\sprintf("CREATE TRIGGER hold BEFORE INSERT ON %1\$s WHEN NEW.relation = '' BEGIN INSERT INTO held SELECT NEW.scope, NEW.object_kind, NEW.object_id, COUNT(*) FROM %1\$s; END", DbalTupleStore::TABLE));

        $store->replace(self::ref('doc:1'), ['viewer' => null], []);

        self::assertSame([['scope' => '', 'kind' => 'doc', 'id' => '1', 'tuples' => 1]], $connection->fetchAllAssociative('SELECT * FROM held'));
        self::assertSame(0, $connection->fetchOne('SELECT COUNT(*) FROM '.DbalTupleStore::TABLE));
    }

    public function testAFailedReplacementLeavesTheTuplesThatWereThere(): void
    {
        $store = $this->store();
        $ann = $this->tuple('doc:1', 'viewer', 'member:ann');
        $bob = $this->tuple('doc:1', 'viewer', 'member:bob');
        $store->update([], [$ann]);

        try {
            $store->replace(self::ref('doc:1'), ['viewer' => null], [$bob, $bob]);
            self::fail('The same tuple written twice should fail.');
        } catch (DriverException) {
            self::assertSame([$ann->key()], self::keys($store->subjects(self::ref('doc:1'), 'viewer', 10)));
        }
    }

    public function testAFailedUpdateLeavesNothingBehind(): void
    {
        $connection = $this->connection();
        $store = $this->store();
        $store->update([], [$this->tuple('doc:1', 'viewer', 'member:ann')]);

        $connection->executeStatement("CREATE TRIGGER refuse BEFORE INSERT ON phil_relation_tuple WHEN NEW.subject_id = 'bad' BEGIN SELECT RAISE(ABORT, 'refused'); END");

        try {
            $store->update([$this->tuple('doc:1', 'viewer', 'member:ann')], [$this->tuple('doc:1', 'viewer', 'member:bad')]);
            self::fail('The update should have failed.');
        } catch (DriverException) {
        }

        self::assertSame(['doc:1#viewer@member:ann'], self::keys($store->subjects(self::ref('doc:1'), 'viewer', 10)));
    }

    #[Override]
    protected function store(): TupleStore
    {
        $connection = $this->connection();
        $store = new DbalTupleStore($connection, $this->clock, scope: $this->scope);
        $connection->executeStatement('DROP TABLE IF EXISTS '.DbalTupleStore::TABLE);
        $manager = $connection->createSchemaManager();
        $manager->migrateSchema($store->configureSchema($manager->introspectSchema()));

        return $store;
    }

    /**
     * @param list<IndexedColumn|UnqualifiedName> $columns
     *
     * @return list<string>
     */
    private function names(array $columns): array
    {
        return array_map(static fn (IndexedColumn|UnqualifiedName $column): string => ($column instanceof IndexedColumn ? $column->getColumnName() : $column)->toString(), $columns);
    }

    private function connection(): Connection
    {
        return $this->connection ??= DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }
}
