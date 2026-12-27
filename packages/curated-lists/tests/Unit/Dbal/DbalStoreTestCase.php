<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\CuratedLists\Contract\CuratedListsStoreInterface;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Tests\Unit\StoreTestCase;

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

        foreach (['phil_curated_list_entry', 'phil_curated_list_collaborator', 'phil_curated_list_owner', 'phil_curated_list'] as $table) {
            if ($schemaManager->tablesExist([$table])) {
                $this->connection->executeStatement('DROP TABLE '.$table);
            }
        }

        foreach (new DbalCuratedListsStore($this->connection)->configureSchema(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $statement) {
            $this->connection->executeStatement($statement);
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
    }

    #[Override]
    protected function newStore(): CuratedListsStoreInterface
    {
        return new DbalCuratedListsStore($this->connection());
    }

    public function testTheEntriesOfVersion01KeepTheirNotesAndTheAuthorsThatCanBeKnown(): void
    {
        $platform = $this->connection()->getDatabasePlatform();
        $store = new DbalCuratedListsStore($this->connection());
        $this->connection()->executeStatement('DROP TABLE phil_curated_list_entry');
        $old = $store->configureSchema(Schema::editor()->create())->getTable('phil_curated_list_entry')->edit()->dropColumnByUnquotedName('note_by')->create();

        foreach (Schema::editor()->addTable($old)->create()->toSql($platform) as $statement) {
            $this->connection()->executeStatement($statement);
        }

        foreach ([['E1', 'As added.', '10:00:00'], ['E2', 'Changed since.', '11:00:00'], ['E3', '', '10:00:00']] as $position => [$id, $note, $updated]) {
            $this->connection()->insert('phil_curated_list_entry', ['id' => $id, 'list_id' => 'L1', 'item_type' => 'game', 'item_id' => $id, 'note' => $note, 'added_by' => 'bob', 'added_at' => '2026-12-04 10:00:00', 'updated_at' => '2026-12-04 '.$updated, 'position' => $position]);
        }

        $schemaManager = $this->connection()->createSchemaManager();
        $current = $schemaManager->introspectSchema();
        $wanted = $store->configureSchema($current);

        foreach ($platform->getAlterSchemaSQL($schemaManager->createComparator()->compareSchemas($current, $wanted)) as $statement) {
            $this->connection()->executeStatement($statement);
        }

        self::assertSame(
            [['As added.', 'bob'], ['Changed since.', null], ['', null]],
            array_map(static fn (Entry $entry): array => [$entry->note, $entry->noteBy], $store->entriesOf('L1')),
        );
        $migrated = $schemaManager->introspectSchema();
        self::assertSame($migrated, $store->configureSchema($migrated));
        self::assertFalse($migrated->getTable('phil_curated_list_entry')->getColumn('note_by')->getNotnull());
        self::assertSame(
            $migrated->getTable('phil_curated_list_entry')->getColumn('added_by')->getCollation(),
            $migrated->getTable('phil_curated_list_entry')->getColumn('note_by')->getCollation(),
        );
    }

    public function testTheCollaboratorsOfVersion02KeepTheirPlaces(): void
    {
        $platform = $this->connection()->getDatabasePlatform();
        $store = new DbalCuratedListsStore($this->connection());
        $this->list('L1', 'ada');
        $this->connection()->executeStatement('DROP TABLE phil_curated_list_collaborator');
        $old = $store->configureSchema(Schema::editor()->create())->getTable('phil_curated_list_collaborator')->edit()->dropColumnByUnquotedName('invited_at')->create();

        foreach (Schema::editor()->addTable($old)->create()->toSql($platform) as $statement) {
            $this->connection()->executeStatement($statement);
        }

        foreach (['cy', 'bob'] as $position => $member) {
            $this->connection()->insert('phil_curated_list_collaborator', ['list_id' => 'L1', 'member_id' => $member, 'position' => $position]);
        }

        $schemaManager = $this->connection()->createSchemaManager();
        $current = $schemaManager->introspectSchema();

        foreach ($platform->getAlterSchemaSQL($schemaManager->createComparator()->compareSchemas($current, $store->configureSchema($current))) as $statement) {
            $this->connection()->executeStatement($statement);
        }

        $store->invite('L1', 'dee', 20, $this->at());

        self::assertSame([['cy', 'bob'], ['dee']], [$store->find('L1')?->collaborators, $store->find('L1')?->invited]);
        $migrated = $schemaManager->introspectSchema();
        self::assertSame($migrated, $store->configureSchema($migrated));
    }

    protected function connection(): Connection
    {
        $this->assertInstanceOf(Connection::class, $this->connection);

        return $this->connection;
    }
}
