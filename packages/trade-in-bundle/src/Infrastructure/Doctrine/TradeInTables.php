<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The bundle's tables. A trade-in is one row, the whole of it in its JSON document, and beside it the columns the
 * queries read: its seller, its status and the moment it was closed, as UTC text that sorts as it reads on every
 * database. The buylist is one row per item and condition.
 *
 * On MySQL and MariaDB the text columns are stored with the `utf8mb4_bin` collation, so that SKUs and references compare
 * byte by byte, as PostgreSQL and SQLite compare them.
 */
final class TradeInTables
{
    public const string TRADE_INS = 'phil_trade_in_trade_ins';

    public const string BUYLIST = 'phil_trade_in_buylist';

    private function __construct()
    {
    }

    /**
     * Adds the tables the schema lacks, for the application's migrations.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        $binary = $platform instanceof AbstractMySQLPlatform;
        $text = static function (string $name, int $length, bool $nullable = false) use ($binary): Column {
            $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$nullable);

            if ($binary) {
                $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
            }

            return $column->create();
        };
        $editor = $schema->edit();

        if (!$schema->hasTable(self::TRADE_INS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::TRADE_INS)
                ->setColumns(
                    $text('id', 64),
                    $text('holder', 64),
                    $text('status', 10),
                    $text('closed_at', 26, true),
                    Column::editor()->setUnquotedName('document')->setTypeName(Types::TEXT)->create(),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->setIndexes(
                    Index::editor()->setUnquotedName('idx_phil_trade_in_holder')->setUnquotedColumnNames('holder', 'id')->create(),
                    Index::editor()->setUnquotedName('idx_phil_trade_in_closed')->setUnquotedColumnNames('status', 'closed_at')->create(),
                )
                ->create());
        }

        if (!$schema->hasTable(self::BUYLIST)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::BUYLIST)
                ->setColumns(
                    $text('sku', 64),
                    $text('item_condition', 10),
                    $text('currency', 3),
                    Column::editor()->setUnquotedName('cash')->setTypeName(Types::BIGINT)->create(),
                    Column::editor()->setUnquotedName('unit_limit')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('sku', 'item_condition')->create())
                ->create());
        }

        return $editor->create();
    }
}
