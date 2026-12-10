<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Infrastructure\Doctrine;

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
 * The package's two tables: the watched carts, one per order, of which only the SHA-256 of each link's token is kept;
 * and the ledger of consents, one row per change, never updated, its choice written `given` or `withdrawn` rather than as
 * a boolean, which each driver reads back its own way. Dates are written in UTC, as text to the microsecond,
 * so that no database moves them to its own time zone and they sort as written.
 *
 * On MySQL and MariaDB the text columns are stored with the `utf8mb4_bin` collation, so that they compare byte by byte,
 * as PostgreSQL and SQLite compare them: `Ann@` and `ann@` stay two addresses.
 */
final class AbandonedCartTables
{
    public const string WATCHES = 'phil_abandoned_cart_watches';

    public const string CONSENTS = 'phil_abandoned_cart_consents';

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

        if (!$schema->hasTable(self::WATCHES)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::WATCHES)
                ->setColumns(
                    $text('order_number', 64),
                    $text('address', 254),
                    $text('last_activity_at', 27),
                    $text('language', 35, true),
                    $text('reminded_at', 27, true),
                    $text('reopen_hash', 64, true),
                    $text('reopen_until', 27, true),
                    $text('unsubscribe_hash', 64, true),
                    $text('unsubscribe_until', 27, true),
                    $text('watch_end', 32, true),
                    $text('ended_at', 27, true),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('order_number')->create())
                ->setIndexes(
                    Index::editor()->setUnquotedName('uniq_phil_abandoned_cart_reopen')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('reopen_hash')->create(),
                    Index::editor()->setUnquotedName('uniq_phil_abandoned_cart_unsubscribe')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('unsubscribe_hash')->create(),
                    Index::editor()->setUnquotedName('idx_phil_abandoned_cart_address')->setUnquotedColumnNames('address')->create(),
                    Index::editor()->setUnquotedName('idx_phil_abandoned_cart_due')->setUnquotedColumnNames('reminded_at', 'watch_end', 'last_activity_at')->create(),
                )
                ->create());
        }

        if (!$schema->hasTable(self::CONSENTS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::CONSENTS)
                ->setColumns(
                    Column::editor()->setUnquotedName('id')->setTypeName(Types::BIGINT)->setAutoincrement(true)->create(),
                    $text('address', 254),
                    $text('choice', 9),
                    $text('recorded_at', 27),
                    $text('source', 32),
                    Column::editor()->setUnquotedName('wording')->setTypeName(Types::TEXT)->create(),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->setIndexes(Index::editor()->setUnquotedName('idx_phil_abandoned_cart_consent_address')->setUnquotedColumnNames('address', 'id')->create())
                ->create());
        }

        return $editor->create();
    }
}
