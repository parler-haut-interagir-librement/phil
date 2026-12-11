<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\InvoicingBundle\Infrastructure\Doctrine\InvoicingSchemaListener;
use Phil\InvoicingBundle\Infrastructure\Doctrine\InvoicingTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvoicingSchemaListener::class)]
#[CoversClass(InvoicingTables::class)]
final class InvoicingSchemaListenerTest extends TestCase
{
    public function testTheTableIsAddedToTheSchemaOfItsConnectionOnly(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener = new InvoicingSchemaListener($connection);

        $event = new GenerateSchemaEventArgs($this->manager($connection), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertTrue($event->getSchema()->hasTable(InvoicingTables::INVOICES));

        $event = new GenerateSchemaEventArgs($this->manager($other), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertFalse($event->getSchema()->hasTable(InvoicingTables::INVOICES));
    }

    public function testTheColumnsAndIndexes(): void
    {
        $schema = InvoicingTables::configure(Schema::editor()->create());
        $table = $schema->getTable(InvoicingTables::INVOICES);
        $columns = [];

        foreach ($table->getColumns() as $column) {
            $columns[$column->getObjectName()->toString()] = [$column->getLength(), $column->getNotnull(), $column->getCollation()];
        }

        self::assertSame([
            'id' => [64, true, null],
            'number' => [32, false, null],
            'customer_reference' => [64, true, null],
            'status' => [8, true, null],
            'due_on' => [10, false, null],
            'document' => [null, true, null],
        ], $columns);
        self::assertSame(IndexType::UNIQUE, $table->getIndex('uniq_phil_invoicing_number')->getType());
        self::assertSame(['customer_reference', 'id'], array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $table->getIndex('idx_phil_invoicing_customer')->getIndexedColumns()));
        self::assertSame(['status', 'due_on'], array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $table->getIndex('idx_phil_invoicing_due')->getIndexedColumns()));
        self::assertSame($schema, InvoicingTables::configure($schema), 'A schema that has the table is kept.');
    }

    public function testTheTextColumnsCompareByteByByteOnMySql(): void
    {
        $table = InvoicingTables::configure(Schema::editor()->create(), new MySQLPlatform())->getTable(InvoicingTables::INVOICES);

        self::assertSame('utf8mb4_bin', $table->getColumn('number')->getCollation());
        self::assertSame('utf8mb4', $table->getColumn('id')->getCharset());
        self::assertNull($table->getColumn('document')->getCollation());
    }

    private function manager(Connection $connection): EntityManagerInterface
    {
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);

        return $manager;
    }
}
