<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The bundle's two tables: the releases, and the pre-orders with their lines in JSON (column `items`, LINES being a
 * word MySQL keeps) and their announced total in minor units, found by release and state in the order they were placed. Dates are written in UTC, as text
 * with microseconds, so that no database moves them to its own time zone and their text sorts as they do.
 *
 * On MySQL and MariaDB the text columns are stored with the `utf8mb4_bin` collation, so that they compare byte by byte,
 * as PostgreSQL and SQLite compare them.
 */
final class PreorderTables
{
    public const string RELEASES = 'phil_preorders_releases';

    public const string PREORDERS = 'phil_preorders_preorders';

    public const string DATE_FORMAT = 'Y-m-d H:i:s.u';

    private function __construct()
    {
    }

    /**
     * Adds the tables the schema lacks.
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

        if (!$schema->hasTable(self::RELEASES)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::RELEASES)
                ->setColumns($text('release_key', 64), $text('expected_on', 26), $text('locks_at', 26, true), $text('state', 16), $text('released_at', 26, true))
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('release_key')->create())
                ->create());
        }

        if (!$schema->hasTable(self::PREORDERS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::PREORDERS)
                ->setColumns(
                    $text('order_number', 64),
                    $text('release_key', 64),
                    Column::editor()->setUnquotedName('items')->setTypeName(Types::TEXT)->create(),
                    $text('placed_at', 26),
                    Column::editor()->setUnquotedName('announced_total')->setTypeName(Types::BIGINT)->create(),
                    $text('currency', 3),
                    $text('state', 16),
                    $text('noticed_at', 26, true),
                    $text('closed_at', 26, true),
                    $text('reminded_at', 26, true),
                    Column::editor()->setUnquotedName('reminders_stopped')->setTypeName(Types::BOOLEAN)->setDefaultValue(false)->create(),
                    $text('notice_requested_at', 26, true),
                    $text('cancellation_due_at', 26, true),
                    $text('billing_due_at', 26, true),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('order_number')->create())
                ->setIndexes(Index::editor()->setUnquotedName('idx_phil_preorders_open')->setUnquotedColumnNames('release_key', 'state', 'placed_at', 'order_number')->create())
                ->create());
        }

        return $editor->create();
    }
}
