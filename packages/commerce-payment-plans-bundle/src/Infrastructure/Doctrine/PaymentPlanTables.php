<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The tables of the plans: `phil_commerce_payment_plan`, one row per order with what was paid and the moments its
 * batches search by, and `phil_commerce_payment_plan_instalment`, its schedule, written once. Amounts are minor units
 * beside their currency; moments are kept in UTC, with the time zone the schedule was counted in.
 */
final class PaymentPlanTables
{
    public const string PLAN = 'phil_commerce_payment_plan';

    public const string INSTALMENT = 'phil_commerce_payment_plan_instalment';

    private function __construct()
    {
    }

    /**
     * The schema with the tables added, each left as it is when the schema already has it.
     */
    public static function configure(Schema $schema): Schema
    {
        $editor = $schema->edit();

        foreach (self::tables() as $name => $table) {
            if (!$schema->hasTable($name)) {
                $editor->addTable($table);
            }
        }

        return $editor->create();
    }

    /**
     * @return array<non-empty-string, Table>
     */
    private static function tables(): array
    {
        return [
            self::PLAN => Table::editor()->setUnquotedName(self::PLAN)
                ->addColumn(self::column('order_number', Types::STRING, true, 64))
                ->addColumn(self::column('terms', Types::STRING, true, 64))
                ->addColumn(self::column('currency', Types::STRING, true, 3))
                ->addColumn(self::column('paid', Types::BIGINT, true))
                ->addColumn(self::column('grace_days', Types::INTEGER, true))
                ->addColumn(self::column('status', Types::STRING, true, 16))
                ->addColumn(self::column('opened_at', Types::DATETIME_UTC_IMMUTABLE, true))
                ->addColumn(self::column('time_zone', Types::STRING, true, 64))
                ->addColumn(self::column('closed_at', Types::DATETIME_UTC_IMMUTABLE, false))
                ->addColumn(self::column('next_due_at', Types::DATETIME_UTC_IMMUTABLE, false))
                ->addColumn(self::column('correct_by', Types::DATETIME_UTC_IMMUTABLE, false))
                ->addColumn(self::column('due_again_at', Types::DATETIME_UTC_IMMUTABLE, false))
                ->addColumn(self::column('version', Types::INTEGER, true))
                ->addPrimaryKeyConstraint(self::primary('order_number'))
                ->addIndex(self::index('idx_phil_payment_plan_due', 'status', 'next_due_at'))
                ->addIndex(self::index('idx_phil_payment_plan_correct_by', 'status', 'correct_by'))
                ->create(),
            self::INSTALMENT => Table::editor()->setUnquotedName(self::INSTALMENT)
                ->addColumn(self::column('order_number', Types::STRING, true, 64))
                ->addColumn(self::column('position', Types::SMALLINT, true))
                ->addColumn(self::column('amount', Types::BIGINT, true))
                ->addColumn(self::column('due_at', Types::DATETIME_UTC_IMMUTABLE, true))
                ->addPrimaryKeyConstraint(self::primary('order_number', 'position'))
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
     * @param non-empty-string $column
     * @param non-empty-string ...$columns
     */
    private static function primary(string $column, string ...$columns): PrimaryKeyConstraint
    {
        return PrimaryKeyConstraint::editor()->setUnquotedColumnNames($column, ...$columns)->create();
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
