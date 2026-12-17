<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\ContentTransferSchemaListener;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\ContentTransferTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContentTransferTables::class)]
#[CoversClass(ContentTransferSchemaListener::class)]
final class SchemaTest extends TestCase
{
    private const array TEXT = ['origin', 'kind', 'source_id', 'target_id'];

    public function testTheIdentityMapIsKeyedBySiteKindAndIdentifier(): void
    {
        $table = ContentTransferTables::configure(Schema::editor()->create())->getTable(ContentTransferTables::IDENTITIES);

        self::assertSame(['origin', 'kind', 'source_id'], $this->primaryKey($table));
        self::assertSame(['origin' => [100, true], 'kind' => [32, true], 'source_id' => [191, true], 'target_id' => [191, true]], $this->columns($table));
        self::assertSame(['phil_content_transfer_identities_target' => ['kind', 'target_id']], $this->indexes($table));
    }

    public function testTheReceiptsHoldTheirPackageUntilItIsReleased(): void
    {
        $table = ContentTransferTables::configure(Schema::editor()->create())->getTable(ContentTransferTables::RECEIPTS);

        self::assertSame(['id'], $this->primaryKey($table));
        self::assertSame([
            'id' => [26, true],
            'origin' => [100, true],
            'source' => [100, false],
            'sha256' => [64, true],
            'exported_at' => [null, true],
            'received_at' => [null, true],
            'items' => [null, true],
            'allow_localhost' => [null, true],
            'imported_at' => [null, false],
            'report' => [null, false],
            'package' => [64 * 1024 * 1024, false],
        ], $this->columns($table));
        self::assertSame(['phil_content_transfer_receipts_origin' => ['origin', 'received_at']], $this->indexes($table));
    }

    public function testThePackageIsALongTextOnMySql(): void
    {
        $sql = implode("\n", ContentTransferTables::configure(Schema::editor()->create(), new MySQLPlatform())->toSql(new MySQLPlatform()));

        self::assertStringContainsString('package LONGTEXT', $sql);
    }

    /**
     * @return iterable<string, array{AbstractMySQLPlatform, string}>
     */
    public static function mysqlPlatforms(): iterable
    {
        yield 'MySQL' => [new MySQLPlatform(), 'utf8mb4_0900_bin'];
        yield 'MariaDB' => [new MariaDBPlatform(), 'utf8mb4_nopad_bin'];
    }

    #[DataProvider('mysqlPlatforms')]
    public function testTheIdentifiersCompareByteByByteWithoutPaddingOnMySqlAndMariaDb(AbstractMySQLPlatform $platform, string $collation): void
    {
        $schema = ContentTransferTables::configure(Schema::editor()->create(), $platform);

        foreach (self::TEXT as $column) {
            self::assertSame($collation, $schema->getTable(ContentTransferTables::IDENTITIES)->getColumn($column)->getCollation(), $column);
            self::assertSame('utf8mb4', $schema->getTable(ContentTransferTables::IDENTITIES)->getColumn($column)->getCharset(), $column);
        }

        foreach (['id', 'origin', 'source', 'sha256'] as $column) {
            self::assertSame($collation, $schema->getTable(ContentTransferTables::RECEIPTS)->getColumn($column)->getCollation(), $column);
        }

        self::assertNull(ContentTransferTables::configure(Schema::editor()->create(), new PostgreSQLPlatform())->getTable(ContentTransferTables::IDENTITIES)->getColumn('origin')->getCollation());
        self::assertNull(ContentTransferTables::configure(Schema::editor()->create())->getTable(ContentTransferTables::RECEIPTS)->getColumn('id')->getCollation());
    }

    public function testTablesAlreadyThereAreKept(): void
    {
        $schema = ContentTransferTables::configure(Schema::editor()->create());
        $again = ContentTransferTables::configure($schema);

        self::assertEquals($schema->getTable(ContentTransferTables::IDENTITIES), $again->getTable(ContentTransferTables::IDENTITIES));
        self::assertCount(2, $again->getTables());
    }

    public function testAMissingTableIsAddedBesideTheOther(): void
    {
        $identities = ContentTransferTables::configure(Schema::editor()->create())->getTable(ContentTransferTables::IDENTITIES);
        $schema = ContentTransferTables::configure(Schema::editor()->setTables($identities)->create());

        self::assertTrue($schema->hasTable(ContentTransferTables::RECEIPTS));
        self::assertCount(2, $schema->getTables());
    }

    public function testTheTablesJoinTheSchemaOfTheirConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new ContentTransferSchemaListener($connection)->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable(ContentTransferTables::IDENTITIES));
        self::assertTrue($event->getSchema()->hasTable(ContentTransferTables::RECEIPTS));
    }

    public function testTheSchemaOfAnotherConnectionIsLeftAlone(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($other), $other->createSchemaManager()->introspectSchema());

        new ContentTransferSchemaListener($connection)->postGenerateSchema($event);

        self::assertSame([], $event->getSchema()->getTables());
    }

    /**
     * @return list<string>
     */
    private function primaryKey(Table $table): array
    {
        return array_map(static fn (UnqualifiedName $name): string => $name->toString(), $table->getPrimaryKeyConstraint()?->getColumnNames() ?? []);
    }

    /**
     * @return array<string, array{?int, bool}>
     */
    private function columns(Table $table): array
    {
        $columns = [];

        foreach ($table->getColumns() as $column) {
            $columns[$column->getObjectName()->toString()] = [$column->getLength(), $column->getNotnull()];
        }

        return $columns;
    }

    /**
     * @return array<string, list<string>>
     */
    private function indexes(Table $table): array
    {
        $indexes = [];

        foreach ($table->getIndexes() as $index) {
            $indexes[$index->getObjectName()->toString()] = array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns());
        }

        return array_filter($indexes, static fn (string $name): bool => 'primary' !== strtolower($name), \ARRAY_FILTER_USE_KEY);
    }

    private function entityManager(Connection $connection): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager($connection, $configuration);
    }
}
