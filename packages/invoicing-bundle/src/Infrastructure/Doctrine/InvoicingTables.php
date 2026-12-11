<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The bundle's table: one row per invoice, the whole invoice in its JSON document, and beside it the columns the
 * queries read — its number, unique once issued, its customer, its status and its due day as `Y-m-d` text, which sorts
 * as it reads on every database.
 *
 * On MySQL and MariaDB the text columns are stored with the `utf8mb4_bin` collation, so that numbers and references
 * compare byte by byte, as PostgreSQL and SQLite compare them.
 */
final class InvoicingTables
{
    public const string INVOICES = 'phil_invoicing_invoices';

    private function __construct()
    {
    }

    /**
     * Adds the table the schema lacks, for the application's migrations.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        if ($schema->hasTable(self::INVOICES)) {
            return $schema;
        }

        $binary = $platform instanceof AbstractMySQLPlatform;
        $text = static function (string $name, int $length, bool $nullable = false) use ($binary): Column {
            $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$nullable);

            if ($binary) {
                $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
            }

            return $column->create();
        };

        return $schema->edit()->addTable(Table::editor()
            ->setUnquotedName(self::INVOICES)
            ->setColumns(
                $text('id', 64),
                $text('number', 32, true),
                $text('customer_reference', 64),
                $text('status', 8),
                $text('due_on', 10, true),
                Column::editor()->setUnquotedName('document')->setTypeName(Types::TEXT)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('uniq_phil_invoicing_number')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('number')->create(),
                Index::editor()->setUnquotedName('idx_phil_invoicing_customer')->setUnquotedColumnNames('customer_reference', 'id')->create(),
                Index::editor()->setUnquotedName('idx_phil_invoicing_due')->setUnquotedColumnNames('status', 'due_on')->create(),
            )
            ->create())->create();
    }
}
