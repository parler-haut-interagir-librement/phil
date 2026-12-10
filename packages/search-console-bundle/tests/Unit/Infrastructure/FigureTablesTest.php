<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\SearchConsoleBundle\Infrastructure\Doctrine\FigureSchemaListener;
use Phil\SearchConsoleBundle\Infrastructure\Doctrine\FigureTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FigureTables::class)]
#[CoversClass(FigureSchemaListener::class)]
final class FigureTablesTest extends TestCase
{
    public function testTheTablesAndTheirKeys(): void
    {
        $schema = FigureTables::configure(Schema::editor()->create());

        self::assertSame(['phil_search_console_days', 'phil_search_console_rows'], FigureTables::ALL);

        $days = $schema->getTable(FigureTables::DAYS);
        $rows = $schema->getTable(FigureTables::ROWS);

        self::assertSame(['property', 'search_type', 'day'], $this->primary($days));
        self::assertSame(['property', 'search_type', 'day', 'key_hash'], $this->primary($rows));
        self::assertSame([64, 16, 10], [$days->getColumn('property')->getLength(), $days->getColumn('search_type')->getLength(), $days->getColumn('day')->getLength()]);
        self::assertSame([64, 16, 10, 64], [$rows->getColumn('property')->getLength(), $rows->getColumn('search_type')->getLength(), $rows->getColumn('day')->getLength(), $rows->getColumn('key_hash')->getLength()]);

        foreach ([$days, $rows] as $table) {
            self::assertSame(['integer', 'integer', 'float', 'float', 'boolean'], array_map(static fn (string $column): string => $table->getColumn($column)->getTypeName(), ['clicks', 'impressions', 'ctr', 'position', 'provisional']));
            self::assertSame('string', $table->getColumn('day')->getTypeName());
            self::assertNull($table->getColumn('property')->getCollation());
        }

        self::assertSame('text', $rows->getColumn('row_keys')->getTypeName());
    }

    public function testNamesCompareByteByByteOnMySql(): void
    {
        $schema = FigureTables::configure(Schema::editor()->create(), new MySQLPlatform());

        foreach (['property', 'search_type', 'day'] as $column) {
            self::assertSame('utf8mb4_bin', $schema->getTable(FigureTables::DAYS)->getColumn($column)->getCollation());
            self::assertSame('utf8mb4', $schema->getTable(FigureTables::ROWS)->getColumn($column)->getCharset());
        }

        self::assertSame('utf8mb4_bin', $schema->getTable(FigureTables::ROWS)->getColumn('key_hash')->getCollation());
        self::assertNull($schema->getTable(FigureTables::ROWS)->getColumn('row_keys')->getCollation());
        self::assertNull(FigureTables::configure(Schema::editor()->create(), new PostgreSQLPlatform())->getTable(FigureTables::DAYS)->getColumn('property')->getCollation());
    }

    public function testATableThereAlreadyIsKept(): void
    {
        $kept = Table::editor()->setUnquotedName(FigureTables::DAYS)->setColumns(...FigureTables::configure(Schema::editor()->create())->getTable(FigureTables::ROWS)->getColumns())->create();
        $schema = FigureTables::configure(Schema::editor()->addTable($kept)->create());

        self::assertTrue($schema->getTable(FigureTables::DAYS)->hasColumn('row_keys'));
        self::assertTrue($schema->hasTable(FigureTables::ROWS));
    }

    public function testTheListenerAddsTheTablesToTheSchemaOfItsConnectionOnly(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener = new FigureSchemaListener($connection);
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($manager, Schema::editor()->create());
        $listener->postGenerateSchema($event);

        foreach (FigureTables::ALL as $table) {
            self::assertTrue($event->getSchema()->hasTable($table));
        }

        $elsewhere = self::createStub(EntityManagerInterface::class);
        $elsewhere->method('getConnection')->willReturn(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        $untouched = new GenerateSchemaEventArgs($elsewhere, Schema::editor()->create());
        $listener->postGenerateSchema($untouched);

        self::assertFalse($untouched->getSchema()->hasTable(FigureTables::DAYS));
    }

    /**
     * @return list<string>
     */
    private function primary(Table $table): array
    {
        return array_map(static fn (UnqualifiedName $name): string => $name->toString(), $table->getPrimaryKeyConstraint()?->getColumnNames() ?? []);
    }
}
