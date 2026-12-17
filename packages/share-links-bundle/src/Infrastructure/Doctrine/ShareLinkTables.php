<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Doctrine;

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
 * The bundle's tables: the links, looked up by the keyed hash of their token; the openings, one row per link, UTC day
 * and fingerprint, with their number; the salt of the current day, the past ones deleted; and the subscriptions of the
 * readers, one per link and keyed hash of their address. Dates are written
 * in UTC, as text to the microsecond, so that no database moves them to its own time zone and they sort as written.
 *
 * On MySQL and MariaDB the text columns are stored with the `utf8mb4_bin` collation, so that they compare byte by byte,
 * as PostgreSQL and SQLite compare them.
 */
final class ShareLinkTables
{
    public const string LINKS = 'phil_share_links';

    public const string VISITS = 'phil_share_link_visits';

    public const string SALTS = 'phil_share_link_salts';

    public const string SUBSCRIPTIONS = 'phil_share_link_subscriptions';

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
        $integer = static fn (string $name, bool $nullable = false): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setNotNull(!$nullable)->create();
        $editor = $schema->edit();

        if (!$schema->hasTable(self::LINKS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::LINKS)
                ->setColumns(
                    $text('id', 255),
                    $text('label', 200),
                    $text('resource_type', 64),
                    $text('resource_id', 255),
                    Column::editor()->setUnquotedName('includes_descendants')->setTypeName(Types::BOOLEAN)->create(),
                    $text('token_hash', 64),
                    $text('created_by', 255),
                    $text('created_at', 27),
                    $text('expires_at', 27, true),
                    $text('password_hash', 255, true),
                    $integer('alert_threshold', true),
                    $text('alerted_at', 27, true),
                    $text('revoked_at', 27, true),
                    $text('revoked_by', 255, true),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->setIndexes(
                    Index::editor()->setUnquotedName('uniq_phil_share_link_token')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('token_hash')->create(),
                    Index::editor()->setUnquotedName('idx_phil_share_link_resource')->setUnquotedColumnNames('resource_type', 'resource_id')->create(),
                )
                ->create());
        }

        if (!$schema->hasTable(self::VISITS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::VISITS)
                ->setColumns($text('link_id', 255), $text('day', 10), $text('fingerprint', 64), $integer('openings'))
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('link_id', 'day', 'fingerprint')->create())
                ->create());
        }

        if (!$schema->hasTable(self::SALTS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::SALTS)
                ->setColumns($text('day', 10), $text('salt', 64))
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('day')->create())
                ->create());
        }

        if (!$schema->hasTable(self::SUBSCRIPTIONS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::SUBSCRIPTIONS)
                ->setColumns(
                    $text('id', 32),
                    $text('link_id', 255),
                    $text('email', 254),
                    $text('email_key', 64),
                    $text('token_hash', 64),
                    $text('sealed', 1024),
                    $text('locale', 35),
                    $text('status', 16),
                    $text('requested_at', 27),
                    $text('confirmed_at', 27, true),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->setIndexes(
                    Index::editor()->setUnquotedName('uniq_phil_share_link_subscription_token')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('token_hash')->create(),
                    Index::editor()->setUnquotedName('uniq_phil_share_link_subscription_email')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('link_id', 'email_key')->create(),
                )
                ->create());
        }

        return $editor->create();
    }
}
