<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The shopping lists' table, one row per list, its lines a JSON object of units by reference in the column `items`
 * (`lines` is a reserved word of MySQL). Dates are written in UTC, as text to the microsecond, so that no database
 * moves them to its own time zone and they sort as written.
 *
 * On MySQL and MariaDB the identifier and the owner are stored with the `utf8mb4_bin` collation, so that they compare
 * byte by byte, as PostgreSQL and SQLite compare them: owners `a1` and `A1` stay two owners.
 */
final class QuickOrderTables
{
    public const string LISTS = 'phil_quick_order_lists';

    private function __construct()
    {
    }

    /**
     * Adds the table the schema lacks, for the application's migrations.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        if ($schema->hasTable(self::LISTS)) {
            return $schema;
        }

        $binary = $platform instanceof AbstractMySQLPlatform;
        $text = static function (string $name, int $length, bool $exact = false) use ($binary): Column {
            $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length);

            if ($exact && $binary) {
                $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
            }

            return $column->create();
        };

        return $schema->edit()
            ->addTable(Table::editor()
                ->setUnquotedName(self::LISTS)
                ->setColumns(
                    $text('id', 32, true),
                    $text('owner', 255, true),
                    $text('name', 255),
                    Column::editor()->setUnquotedName('items')->setTypeName(Types::TEXT)->create(),
                    $text('created_at', 27),
                    $text('changed_at', 27),
                    Column::editor()->setUnquotedName('version')->setTypeName(Types::INTEGER)->create(),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->setIndexes(Index::editor()->setUnquotedName('idx_phil_quick_order_lists_owner')->setUnquotedColumnNames('owner', 'created_at')->create())
                ->create())
            ->create();
    }
}
