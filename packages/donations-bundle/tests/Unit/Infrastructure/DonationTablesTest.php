<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Phil\DonationsBundle\Infrastructure\Doctrine\DonationTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The columns are what a migration writes once: a length or a null allowed by mistake would outlive the fix.
 */
#[CoversClass(DonationTables::class)]
final class DonationTablesTest extends TestCase
{
    public function testTheGifts(): void
    {
        $table = DonationTables::configure(Schema::editor()->create())->getTable(DonationTables::DONATION);

        self::assertSame([
            'id' => [Types::STRING, 191, true],
            'fund' => [Types::STRING, 64, true],
            'amount' => [Types::BIGINT, null, true],
            'refunded' => [Types::BIGINT, null, true],
            'currency' => [Types::STRING, 3, true],
            'frequency' => [Types::STRING, 16, true],
            'order_number' => [Types::STRING, 64, true],
            'customer' => [Types::STRING, 255, false],
            'received_at' => [Types::DATETIME_UTC_IMMUTABLE, null, true],
            'pledge' => [Types::STRING, 25, false],
            'tribute_kind' => [Types::STRING, 16, false],
            'tribute_name' => [Types::STRING, 120, false],
            'tribute_notify' => [Types::STRING, 254, false],
            'message' => [Types::STRING, 280, false],
            'public_message' => [Types::BOOLEAN, null, true],
            'anonymous' => [Types::BOOLEAN, null, true],
            'tax_receipt' => [Types::STRING, 32, false],
        ], $this->columns($table));
        self::assertSame(['id'], $this->primaryKey($table));
        self::assertSame([
            'idx_phil_donation_customer' => ['customer'],
            'idx_phil_donation_tax_receipt' => ['tax_receipt'],
            'idx_phil_donation_order' => ['order_number'],
            'idx_phil_donation_fund' => ['fund', 'received_at'],
        ], $this->indexes($table));
    }

    /**
     * The default collation of MySQL reads `A-1` and `a-1` as one gift, the second written over the first.
     */
    public function testMySqlTellsTheIdentifiersApart(): void
    {
        $collations = [];

        foreach (DonationTables::configure(Schema::editor()->create(), new MySQLPlatform())->getTables() as $table) {
            foreach ($table->getColumns() as $column) {
                if (null !== $column->getCollation()) {
                    $collations[] = [$table->getObjectName()->toString(), $column->getObjectName()->toString(), $column->getCharset(), $column->getCollation()];
                }
            }
        }

        $exact = static fn (string $table, string ...$columns): array => array_map(static fn (string $column): array => [$table, $column, 'utf8mb4', 'utf8mb4_bin'], array_values($columns));
        self::assertSame([
            ...$exact('phil_donation', 'id', 'fund', 'order_number', 'customer', 'tribute_notify', 'tax_receipt'),
            ...$exact('phil_donation_pledge', 'id', 'fund', 'customer', 'subscription'),
        ], $collations);
        self::assertNull(DonationTables::configure(Schema::editor()->create(), new SQLitePlatform())->getTable('phil_donation')->getColumn('id')->getCollation());
    }

    public function testThePledges(): void
    {
        $table = DonationTables::configure(Schema::editor()->create())->getTable(DonationTables::PLEDGE);

        self::assertSame([
            'id' => [Types::STRING, 25, true],
            'fund' => [Types::STRING, 64, true],
            'amount' => [Types::BIGINT, null, true],
            'currency' => [Types::STRING, 3, true],
            'customer' => [Types::STRING, 255, false],
            'started_at' => [Types::DATETIME_UTC_IMMUTABLE, null, true],
            'time_zone' => [Types::STRING, 64, true],
            'status' => [Types::STRING, 16, true],
            'next_due_at' => [Types::DATETIME_UTC_IMMUTABLE, null, true],
            'charges' => [Types::INTEGER, null, true],
            'cancelled_at' => [Types::DATETIME_UTC_IMMUTABLE, null, false],
            'anonymous' => [Types::BOOLEAN, null, true],
            'subscription' => [Types::STRING, 64, false],
        ], $this->columns($table));
        self::assertSame(['id'], $this->primaryKey($table));
        self::assertSame([
            'idx_phil_donation_pledge_fund' => ['fund', 'status'],
            'idx_phil_donation_pledge_due' => ['status', 'next_due_at'],
            'idx_phil_donation_pledge_customer' => ['customer'],
        ], $this->indexes($table));
    }

    /**
     * @return array<string, array{string, ?int, bool}>
     */
    private function columns(Table $table): array
    {
        $columns = [];

        foreach ($table->getColumns() as $column) {
            $columns[$column->getObjectName()->toString()] = [$column->getTypeName(), $column->getLength(), $column->getNotnull()];
        }

        return $columns;
    }

    /**
     * @return list<string>
     */
    private function primaryKey(Table $table): array
    {
        return array_map(static fn (UnqualifiedName $name): string => $name->toString(), $table->getPrimaryKeyConstraint()?->getColumnNames() ?? []);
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

        // DBAL lists the primary key among the indexes too, under that name.
        unset($indexes['primary']);

        return $indexes;
    }
}
