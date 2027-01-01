<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Doctrine;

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
 * The bundle's five tables: the offers, each kept in JSON; the codes, with the counts their claims change in one
 * `UPDATE` and the limits that `UPDATE` reads beside them, their terms kept in JSON; the uses, one by code and order;
 * the customers of the codes once per customer, one by code and customer, whose primary key refuses a second use
 * even to two orders placed at once; and the codes sent to the person they were drawn for. Dates are written in UTC,
 * as text, so that no database moves them to its own time zone.
 *
 * On MySQL and MariaDB the text columns are stored with the `utf8mb4_bin` collation, so that they compare byte by byte,
 * as PostgreSQL and SQLite compare them.
 */
final class CouponTables
{
    public const string OFFERS = 'phil_coupons_offers';

    public const string CODES = 'phil_coupons_codes';

    public const string REDEMPTIONS = 'phil_coupons_redemptions';

    public const string CUSTOMER_USES = 'phil_coupons_customer_uses';

    public const string DELIVERIES = 'phil_coupons_deliveries';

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
        $integer = static fn (string $name, string $type = Types::INTEGER, bool $nullable = false): Column => Column::editor()
            ->setUnquotedName($name)->setTypeName($type)->setNotNull(!$nullable)->create();
        $json = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->create();
        $editor = $schema->edit();

        if (!$schema->hasTable(self::OFFERS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::OFFERS)
                ->setColumns($text('id', 64), $json('offer'))
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->create());
        }

        if (!$schema->hasTable(self::CODES)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::CODES)
                ->setColumns(
                    $text('code', 32),
                    $text('offer', 64),
                    $text('source', 160, true),
                    $integer('max_uses', nullable: true),
                    $integer('budget', Types::BIGINT, true),
                    $integer('uses'),
                    $integer('spent', Types::BIGINT),
                    $integer('archived', Types::SMALLINT),
                    $text('created_at', 20),
                    $json('terms'),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('code')->create())
                ->setIndexes(
                    Index::editor()->setUnquotedName('uniq_phil_coupons_source')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('source')->create(),
                    Index::editor()->setUnquotedName('idx_phil_coupons_offer')->setUnquotedColumnNames('offer')->create(),
                )
                ->create());
        }

        if (!$schema->hasTable(self::REDEMPTIONS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::REDEMPTIONS)
                ->setColumns(
                    $text('code', 32),
                    $text('order_ref', 128),
                    $text('customer', 128, true),
                    $integer('discount', Types::BIGINT),
                    $text('currency', 3),
                    $text('redeemed_at', 20),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('code', 'order_ref')->create())
                ->setIndexes(Index::editor()->setUnquotedName('idx_phil_coupons_order')->setUnquotedColumnNames('order_ref')->create())
                ->create());
        }

        if (!$schema->hasTable(self::CUSTOMER_USES)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::CUSTOMER_USES)
                ->setColumns($text('code', 32), $text('customer', 128), $text('order_ref', 128))
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('code', 'customer')->create())
                ->setIndexes(Index::editor()->setUnquotedName('idx_phil_coupons_customer_order')->setUnquotedColumnNames('order_ref')->create())
                ->create());
        }

        if (!$schema->hasTable(self::DELIVERIES)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::DELIVERIES)
                ->setColumns($text('code', 32), $text('sent_at', 20))
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('code')->create())
                ->create());
        }

        return $editor->create();
    }
}
