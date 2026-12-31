<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use InvalidArgumentException;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\RentalTables;
use Phil\EquipmentRentalBundle\Tests\Fixture\RentalWorld;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RentalTables::class)]
final class RentalTablesTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function prefixes(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Rental_'];
        yield 'a digit first' => ['1rental_'];
        yield 'too long' => [str_repeat('a', 41)];
        yield 'a line break' => ["rental_\n"];
    }

    #[DataProvider('prefixes')]
    public function testAPrefixHasAShape(string $prefix): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RentalTables($prefix);
    }

    public function testAPrefixRefusedIsShownCut(): void
    {
        $this->expectExceptionMessageIsOrContains('"'.str_repeat('a', 59).'…" is not a prefix');
        new RentalTables(str_repeat('a', 100));
    }

    public function testNoNameIsLongerThanAServerTakes(): void
    {
        foreach (new RentalTables(str_repeat('a', 40))->definitions(new SQLitePlatform()) as $table) {
            self::assertLessThanOrEqual(63, \strlen($table->getObjectName()->toString()));

            foreach ($table->getIndexes() as $index) {
                self::assertLessThanOrEqual(63, \strlen($index->getObjectName()->toString()));
            }
        }
    }

    public function testTheIdentifiersCompareByteByByte(): void
    {
        $tables = new RentalTables();

        foreach ([[new MySQLPlatform(), 'utf8mb4_bin'], [new PostgreSQLPlatform(), 'C']] as [$platform, $collation]) {
            foreach ($tables->definitions($platform) as $table) {
                foreach ($table->getPrimaryKeyConstraint()?->getColumnNames() ?? [] as $name) {
                    $column = $table->getColumn($name->toString());

                    if (null !== $column->getLength()) {
                        self::assertSame($collation, $column->getCollation());
                    }
                }
            }
        }
    }

    /**
     * A change here is one the applications write a migration for.
     */
    public function testTheTablesAreThoseOfTheDocumentation(): void
    {
        $tables = [];

        foreach (new RentalTables('r_')->definitions(new MySQLPlatform()) as $table) {
            $columns = [];

            foreach ($table->getColumns() as $column) {
                $columns[] = $column->getObjectName()->toString().' '.$column->getTypeName().(null === $column->getLength() ? '' : '('.$column->getLength().')')
                    .('utf8mb4_bin' === $column->getCollation() && 'utf8mb4' === $column->getCharset() ? ' binary' : '').($column->getNotnull() ? '' : ' null');
            }

            $indexes = [];

            foreach ($table->getIndexes() as $index) {
                if ('primary' === $index->getObjectName()->toString()) {
                    continue;
                }

                $names = array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns());
                $indexes[] = $index->getObjectName()->toString().' '.strtolower($index->getType()->name).' ('.implode(', ', $names).')';
            }

            $key = array_map(static fn (UnqualifiedName $name): string => $name->toString(), $table->getPrimaryKeyConstraint()?->getColumnNames() ?? []);
            $tables[$table->getObjectName()->toString()] = [implode(', ', $key), $columns, $indexes];
        }

        self::assertSame(require __DIR__.'/tables.php', $tables);
        self::assertSame(array_keys($tables), new RentalTables('r_')->names());
    }

    public function testASchemaTakesTheTablesItLacksAndDiffersNoMore(): void
    {
        $tables = new RentalTables();
        $schema = $tables->configureSchema(Schema::editor()->create(), new SQLitePlatform());
        self::assertCount(9, $schema->getTables());
        self::assertCount(9, $tables->configureSchema($schema, new SQLitePlatform())->getTables());

        $world = RentalWorld::sqlite();
        $manager = $world->connection->createSchemaManager();
        $comparator = $manager->createComparator();

        foreach ($world->tables->definitions($world->connection->getDatabasePlatform()) as $table) {
            self::assertTrue($comparator->compareTables($manager->introspectTableByUnquotedName($table->getObjectName()->toString()), $table)->isEmpty());
        }
    }
}
