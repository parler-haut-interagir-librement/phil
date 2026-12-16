<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferSchemaListener;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OwnershipTransferTables::class)]
#[CoversClass(OwnershipTransferSchemaListener::class)]
final class SchemaTest extends TestCase
{
    public function testTheTableItsColumnsAndItsIndexes(): void
    {
        $table = OwnershipTransferTables::configure(Schema::editor()->create())->getTable(OwnershipTransferTables::TRANSFERS);

        self::assertSame(['id'], null === $table->getPrimaryKeyConstraint()?->getColumnNames() ? [] : array_map(static fn (UnqualifiedName $name): string => $name->toString(), $table->getPrimaryKeyConstraint()->getColumnNames()));
        $columns = [];

        foreach ($table->getColumns() as $column) {
            $columns[$column->getObjectName()->toString()] = [$column->getLength(), $column->getNotnull()];
        }

        self::assertSame([
            'id' => [26, true],
            'resource_type' => [32, true],
            'resource_id' => [191, true],
            'pending_resource' => [224, false],
            'from_member' => [191, false],
            'to_member' => [191, false],
            'kept_role' => [32, false],
            'status' => [16, true],
            'offered_at' => [null, true],
            'expires_at' => [null, false],
            'settled_at' => [null, false],
            'settled_by' => [191, false],
            'reason' => [null, false],
        ], $columns);

        $indexes = [];

        foreach ($table->getIndexes() as $index) {
            $indexes[$index->getObjectName()->toString()] = [IndexType::UNIQUE === $index->getType(), array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns())];
        }

        self::assertSame([
            'phil_ownership_transfers_pending' => [true, ['pending_resource']],
            'phil_ownership_transfers_resource' => [false, ['resource_type', 'resource_id', 'offered_at']],
            'phil_ownership_transfers_to' => [false, ['to_member', 'status']],
            'phil_ownership_transfers_from' => [false, ['from_member', 'status']],
            'phil_ownership_transfers_expiry' => [false, ['status', 'expires_at']],
            'phil_ownership_transfers_settled_by' => [false, ['settled_by']],
        ], array_filter($indexes, static fn (string $name): bool => 'primary' !== strtolower($name), \ARRAY_FILTER_USE_KEY));
    }

    public function testTheIdentifiersCompareByteByByteOnMySql(): void
    {
        $table = OwnershipTransferTables::configure(Schema::editor()->create(), new MySQLPlatform())->getTable(OwnershipTransferTables::TRANSFERS);

        foreach (['id', 'resource_type', 'resource_id', 'pending_resource', 'from_member', 'to_member', 'kept_role', 'status', 'settled_by'] as $column) {
            self::assertSame('utf8mb4_bin', $table->getColumn($column)->getCollation(), $column);
            self::assertSame('utf8mb4', $table->getColumn($column)->getCharset(), $column);
        }

        self::assertNull(OwnershipTransferTables::configure(Schema::editor()->create(), new PostgreSQLPlatform())->getTable(OwnershipTransferTables::TRANSFERS)->getColumn('id')->getCollation());
        self::assertNull(OwnershipTransferTables::configure(Schema::editor()->create())->getTable(OwnershipTransferTables::TRANSFERS)->getColumn('id')->getCollation());
    }

    public function testATableAlreadyThereIsKept(): void
    {
        $schema = OwnershipTransferTables::configure(Schema::editor()->create());

        self::assertSame($schema, OwnershipTransferTables::configure($schema));
    }

    public function testTheTableJoinsTheSchemaOfItsConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new OwnershipTransferSchemaListener($connection)->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable(OwnershipTransferTables::TRANSFERS));
    }

    public function testTheSchemaOfAnotherConnectionIsLeftAlone(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($other), $other->createSchemaManager()->introspectSchema());

        new OwnershipTransferSchemaListener($connection)->postGenerateSchema($event);

        self::assertSame([], $event->getSchema()->getTables());
    }

    private function entityManager(Connection $connection): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager($connection, $configuration);
    }
}
