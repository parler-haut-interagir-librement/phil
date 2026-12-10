<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The bundle's tables:
 *
 * - the totals of each day, by property, type of search and day, the day written `YYYY-MM-DD`, Search Console's;
 * - the detailed rows of each day, by property, type of search, day and the SHA-256 of their keys, the keys kept in
 *   JSON exactly as Google gave them.
 *
 * On MySQL and MariaDB the names, types, days and hashes are stored with the `utf8mb4_bin` collation, so that they
 * compare byte by byte, as PostgreSQL and SQLite compare them.
 */
final class FigureTables
{
    public const string DAYS = 'phil_search_console_days';

    public const string ROWS = 'phil_search_console_rows';

    public const array ALL = [self::DAYS, self::ROWS];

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
        $figures = [
            self::integer('clicks'),
            self::integer('impressions'),
            self::float('ctr'),
            self::float('position'),
            Column::editor()->setUnquotedName('provisional')->setTypeName(Types::BOOLEAN)->create(),
        ];

        return [
            self::DAYS => self::table(self::DAYS, [
                self::string('property', 64, $binary),
                self::string('search_type', 16, $binary),
                self::string('day', 10, $binary),
                ...$figures,
            ], ['property', 'search_type', 'day']),
            self::ROWS => self::table(self::ROWS, [
                self::string('property', 64, $binary),
                self::string('search_type', 16, $binary),
                self::string('day', 10, $binary),
                self::string('key_hash', 64, $binary),
                Column::editor()->setUnquotedName('row_keys')->setTypeName(Types::TEXT)->create(),
                ...$figures,
            ], ['property', 'search_type', 'day', 'key_hash']),
        ];
    }

    /**
     * @param non-empty-string                 $name
     * @param list<Column>                     $columns
     * @param non-empty-list<non-empty-string> $primary
     */
    private static function table(string $name, array $columns, array $primary): Table
    {
        return Table::editor()
            ->setUnquotedName($name)
            ->setColumns(...$columns)
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames(...$primary)->create())
            ->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function string(string $name, int $length, bool $binary): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length);

        if ($binary) {
            $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return $column->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function integer(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function float(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::FLOAT)->create();
    }
}
