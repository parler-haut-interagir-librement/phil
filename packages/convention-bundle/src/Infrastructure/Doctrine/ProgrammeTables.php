<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The bundle's tables: the rooms, the slots — their start and end as Unix timestamps beside the name of their time
 * zone —, the sessions, with their fee and the source they were imported from, the sign-ups, made at a moment kept in
 * microseconds, with the order that paid them, and the refunds already handled.
 *
 * On MySQL and MariaDB the identifiers and the people's references are stored with the `utf8mb4_bin` collation, so
 * that they compare byte by byte, as PostgreSQL and SQLite compare them.
 */
final class ProgrammeTables
{
    public const string ROOMS = 'phil_convention_rooms';

    public const string SLOTS = 'phil_convention_slots';

    public const string SESSIONS = 'phil_convention_sessions';

    public const string SIGN_UPS = 'phil_convention_sign_ups';

    public const string REFUNDS = 'phil_convention_refunds';

    public const array ALL = [self::ROOMS, self::SLOTS, self::SESSIONS, self::SIGN_UPS, self::REFUNDS];

    private function __construct()
    {
    }

    /**
     * Adds the tables the schema lacks.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        $binary = $platform instanceof AbstractMySQLPlatform;
        $editor = $schema->edit();

        foreach (self::tables($binary) as $name => $table) {
            if (!$schema->hasTable($name)) {
                $editor->addTable($table);
            }
        }

        return $editor->create();
    }

    /**
     * @return array<string, Table>
     */
    private static function tables(bool $binary): array
    {
        return [
            self::ROOMS => self::table(self::ROOMS, [
                self::string('id', 36, $binary),
                self::string('name', 200, false),
                self::integer('table_count'),
                self::string('venue', 36, $binary, true),
            ]),
            self::SLOTS => self::table(self::SLOTS, [
                self::string('id', 36, $binary),
                self::string('name', 200, false),
                self::bigint('starts_at'),
                self::bigint('ends_at'),
                self::string('timezone', 64, $binary),
            ]),
            self::SESSIONS => self::table(self::SESSIONS, [
                self::string('id', 36, $binary),
                self::string('title', 200, false),
                self::string('slot_id', 36, $binary),
                self::string('room_id', 36, $binary),
                self::integer('table_count'),
                self::integer('min_seats'),
                self::integer('max_seats'),
                self::string('language', 35, $binary, true),
                self::string('calendar_event', 36, $binary, true),
                self::integer('fee_minor_units', true),
                self::string('fee_currency', 3, $binary, true),
                self::string('source', 100, $binary, true),
            ], ['slot_id', 'room_id', 'source']),
            self::SIGN_UPS => self::table(self::SIGN_UPS, [
                self::string('id', 36, $binary),
                self::string('session_id', 36, $binary),
                self::string('person', 190, $binary),
                self::string('role', 16, $binary),
                self::integer('table_number', true),
                self::integer('asked_table', true),
                self::bigint('signed_at'),
                self::string('paid_order', 64, $binary, true),
            ], ['session_id', 'person', 'paid_order']),
            self::REFUNDS => self::table(self::REFUNDS, [
                self::string('id', 36, $binary),
                self::string('paid_order', 64, $binary),
            ]),
        ];
    }

    /**
     * @param non-empty-string       $name
     * @param list<Column>           $columns
     * @param list<non-empty-string> $indexed the columns indexed one by one
     */
    private static function table(string $name, array $columns, array $indexed = []): Table
    {
        $table = Table::editor()
            ->setUnquotedName($name)
            ->setColumns(...$columns)
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create());

        foreach ($indexed as $column) {
            $table->addIndex(Index::editor()->setUnquotedName($name.'_'.$column)->setUnquotedColumnNames($column)->create());
        }

        return $table->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function string(string $name, int $length, bool $binary, bool $nullable = false): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$nullable);

        if ($binary) {
            $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return $column->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function integer(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setNotNull(!$nullable)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function bigint(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::BIGINT)->create();
    }
}
