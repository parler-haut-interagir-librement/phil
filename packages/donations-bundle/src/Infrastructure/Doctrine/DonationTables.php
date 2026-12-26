<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Tribute;

/**
 * The tables of the gifts: `phil_donation`, each gift with what is refunded of it, and `phil_donation_pledge`, the
 * monthly pledges with the time zone their day is counted in. Amounts are minor units beside their currency; moments
 * are kept in UTC.
 */
final class DonationTables
{
    public const string DONATION = 'phil_donation';

    public const string PLEDGE = 'phil_donation_pledge';

    private function __construct()
    {
    }

    /**
     * The schema with the tables added, each left as it is when the schema already has it.
     *
     * @param AbstractPlatform|null $platform the platform the tables are created on: MySQL and MariaDB compare the
     *                                        identifiers byte by byte only when it is given
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        $editor = $schema->edit();

        foreach (self::tables($platform instanceof AbstractMySQLPlatform) as $name => $table) {
            if (!$schema->hasTable($name)) {
                $editor->addTable($table);
            }
        }

        return $editor->create();
    }

    /**
     * @return array<non-empty-string, Table>
     */
    private static function tables(bool $isMySql): array
    {
        return [
            self::DONATION => Table::editor()->setUnquotedName(self::DONATION)
                ->addColumn(self::identifier('id', true, Donation::MAX_ID, $isMySql))
                ->addColumn(self::identifier('fund', true, 64, $isMySql))
                ->addColumn(self::column('amount', Types::BIGINT, true))
                ->addColumn(self::column('refunded', Types::BIGINT, true))
                ->addColumn(self::column('currency', Types::STRING, true, 3))
                ->addColumn(self::column('frequency', Types::STRING, true, 16))
                ->addColumn(self::identifier('order_number', true, 64, $isMySql))
                ->addColumn(self::identifier('customer', false, 255, $isMySql))
                ->addColumn(self::column('received_at', Types::DATETIME_UTC_IMMUTABLE, true))
                ->addColumn(self::column('pledge', Types::STRING, false, 25))
                ->addColumn(self::column('tribute_kind', Types::STRING, false, 16))
                ->addColumn(self::column('tribute_name', Types::STRING, false, Tribute::MAX_NAME))
                ->addColumn(self::identifier('tribute_notify', false, 254, $isMySql))
                ->addColumn(self::column('message', Types::STRING, false, Donation::MAX_MESSAGE))
                ->addColumn(self::column('public_message', Types::BOOLEAN, true))
                ->addColumn(self::column('anonymous', Types::BOOLEAN, true))
                ->addColumn(self::identifier('tax_receipt', false, Donation::MAX_TAX_RECEIPT, $isMySql))
                ->addPrimaryKeyConstraint(self::primary('id'))
                ->addIndex(self::index('idx_phil_donation_customer', 'customer'))
                ->addIndex(self::index('idx_phil_donation_tax_receipt', 'tax_receipt'))
                ->addIndex(self::index('idx_phil_donation_order', 'order_number'))
                ->addIndex(self::index('idx_phil_donation_fund', 'fund', 'received_at'))
                ->create(),
            self::PLEDGE => Table::editor()->setUnquotedName(self::PLEDGE)
                ->addColumn(self::identifier('id', true, 25, $isMySql))
                ->addColumn(self::identifier('fund', true, 64, $isMySql))
                ->addColumn(self::column('amount', Types::BIGINT, true))
                ->addColumn(self::column('currency', Types::STRING, true, 3))
                ->addColumn(self::identifier('customer', false, 255, $isMySql))
                ->addColumn(self::column('started_at', Types::DATETIME_UTC_IMMUTABLE, true))
                ->addColumn(self::column('time_zone', Types::STRING, true, 64))
                ->addColumn(self::column('status', Types::STRING, true, 16))
                ->addColumn(self::column('next_due_at', Types::DATETIME_UTC_IMMUTABLE, true))
                ->addColumn(self::column('charges', Types::INTEGER, true))
                ->addColumn(self::column('cancelled_at', Types::DATETIME_UTC_IMMUTABLE, false))
                ->addColumn(self::column('anonymous', Types::BOOLEAN, true))
                ->addColumn(self::identifier('subscription', false, 64, $isMySql))
                ->addPrimaryKeyConstraint(self::primary('id'))
                ->addIndex(self::index('idx_phil_donation_pledge_fund', 'fund', 'status'))
                ->addIndex(self::index('idx_phil_donation_pledge_due', 'status', 'next_due_at'))
                ->addIndex(self::index('idx_phil_donation_pledge_customer', 'customer'))
                ->create(),
        ];
    }

    /**
     * @param non-empty-string $name
     */
    private static function column(string $name, string $type, bool $required, ?int $length = null): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName($type)->setLength($length)->setNotNull($required)->create();
    }

    /**
     * An identifier of the application, or an e-mail address, where `A-1` and `a-1`, or `zoe` and `zoé`, are two: the
     * default collation of MySQL and MariaDB reads them as one, and would show or erase the gifts of someone else.
     *
     * @param non-empty-string $name
     */
    private static function identifier(string $name, bool $required, int $length, bool $isMySql): Column
    {
        $column = self::column($name, Types::STRING, $required, $length);

        return $isMySql ? $column->edit()->setCharset('utf8mb4')->setCollation('utf8mb4_bin')->create() : $column;
    }

    /**
     * @param non-empty-string $column
     */
    private static function primary(string $column): PrimaryKeyConstraint
    {
        return PrimaryKeyConstraint::editor()->setUnquotedColumnNames($column)->create();
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string $column
     * @param non-empty-string ...$columns
     */
    private static function index(string $name, string $column, string ...$columns): Index
    {
        return Index::editor()->setUnquotedName($name)->setUnquotedColumnNames($column, ...$columns)->create();
    }
}
