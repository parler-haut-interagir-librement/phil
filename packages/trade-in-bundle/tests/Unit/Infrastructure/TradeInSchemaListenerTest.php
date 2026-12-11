<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\TradeInBundle\Infrastructure\Doctrine\TradeInSchemaListener;
use Phil\TradeInBundle\Infrastructure\Doctrine\TradeInTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TradeInSchemaListener::class)]
#[CoversClass(TradeInTables::class)]
final class TradeInSchemaListenerTest extends TestCase
{
    public function testTheTablesAreAddedToTheSchemaOfTheirConnectionOnly(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener = new TradeInSchemaListener($connection);

        $event = new GenerateSchemaEventArgs($this->manager($connection), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertTrue($event->getSchema()->hasTable(TradeInTables::TRADE_INS));
        self::assertTrue($event->getSchema()->hasTable(TradeInTables::BUYLIST));

        $event = new GenerateSchemaEventArgs($this->manager($other), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertFalse($event->getSchema()->hasTable(TradeInTables::TRADE_INS));
    }

    public function testTheColumnsAndIndexes(): void
    {
        $schema = TradeInTables::configure(Schema::editor()->create());

        self::assertSame([
            'id' => [64, true, null],
            'holder' => [64, true, null],
            'status' => [10, true, null],
            'closed_at' => [26, false, null],
            'document' => [null, true, null],
        ], $this->columns($schema->getTable(TradeInTables::TRADE_INS)));
        self::assertSame([
            'sku' => [64, true, null],
            'item_condition' => [10, true, null],
            'currency' => [3, true, null],
            'cash' => [null, true, null],
            'unit_limit' => [null, false, null],
        ], $this->columns($schema->getTable(TradeInTables::BUYLIST)));

        $tradeIns = $schema->getTable(TradeInTables::TRADE_INS);
        self::assertSame(['holder', 'id'], $this->indexed($tradeIns, 'idx_phil_trade_in_holder'));
        self::assertSame(['status', 'closed_at'], $this->indexed($tradeIns, 'idx_phil_trade_in_closed'));
        self::assertSame(['sku', 'item_condition'], array_map(static fn (UnqualifiedName $name): string => $name->toString(), $schema->getTable(TradeInTables::BUYLIST)->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
    }

    public function testATableAlreadyThereIsKept(): void
    {
        $schema = TradeInTables::configure(Schema::editor()->create());
        $again = TradeInTables::configure($schema);

        self::assertEquals($schema->getTable(TradeInTables::TRADE_INS), $again->getTable(TradeInTables::TRADE_INS));
        self::assertEquals($schema->getTable(TradeInTables::BUYLIST), $again->getTable(TradeInTables::BUYLIST));

        $onlyTradeIns = Schema::editor()->create();
        $onlyTradeIns = TradeInTables::configure($onlyTradeIns);

        $withoutBuylist = $onlyTradeIns->edit()->dropTableByUnquotedName(TradeInTables::BUYLIST)->create();
        self::assertTrue(TradeInTables::configure($withoutBuylist)->hasTable(TradeInTables::BUYLIST));
    }

    public function testTheTextColumnsCompareByteByByteOnMySql(): void
    {
        $schema = TradeInTables::configure(Schema::editor()->create(), new MySQLPlatform());

        self::assertSame('utf8mb4_bin', $schema->getTable(TradeInTables::TRADE_INS)->getColumn('holder')->getCollation());
        self::assertSame('utf8mb4', $schema->getTable(TradeInTables::BUYLIST)->getColumn('sku')->getCharset());
        self::assertNull($schema->getTable(TradeInTables::TRADE_INS)->getColumn('document')->getCollation());
    }

    /**
     * @return array<string, array{?int, bool, ?string}>
     */
    private function columns(Table $table): array
    {
        $columns = [];

        foreach ($table->getColumns() as $column) {
            $columns[$column->getObjectName()->toString()] = [$column->getLength(), $column->getNotnull(), $column->getCollation()];
        }

        return $columns;
    }

    /**
     * @return list<string>
     */
    private function indexed(Table $table, string $index): array
    {
        return array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $table->getIndex($index)->getIndexedColumns());
    }

    private function manager(Connection $connection): EntityManagerInterface
    {
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);

        return $manager;
    }
}
