<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Integration\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\Rules;

/**
 * The table of the bundle, under a prefix: `<prefix>entry`, one row per entry written by hand into a timeline. Dates
 * are kept as their text, beside the minute the start sorts at, which orders the rows.
 *
 * **Keys compare byte by byte.** On MySQL and MariaDB, the timeline and the identifier are stored in `utf8mb4` with the
 * `utf8mb4_bin` collation, where a server's default would read `Entry-7` as `entry-7`.
 */
final class TimelineTables
{
    public const string DEFAULT_PREFIX = 'phil_timeline_';

    public const string PREFIX_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/D';

    private function __construct()
    {
    }

    /**
     * @return non-empty-string
     */
    public static function entries(string $prefix = self::DEFAULT_PREFIX): string
    {
        if (1 !== preg_match(self::PREFIX_PATTERN, $prefix)) {
            throw new InvalidArgumentException('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_".');
        }

        return $prefix.'entry';
    }

    /**
     * Adds the table to the schema, when it is not there yet.
     */
    public static function configure(Schema $schema, string $prefix = self::DEFAULT_PREFIX, ?AbstractPlatform $platform = null): Schema
    {
        $table = self::entries($prefix);

        if ($schema->hasTable($table)) {
            return $schema;
        }

        $binary = $platform instanceof AbstractMySQLPlatform;

        return $schema->edit()->addTable(Table::editor()
            ->setUnquotedName($table)
            ->setColumns(
                self::string('timeline', Rules::MAX_ID_LENGTH, binary: $binary),
                self::string('id', Rules::MAX_ID_LENGTH, binary: $binary),
                self::string('title', Rules::MAX_TITLE_LENGTH),
                self::string('date', FuzzyDate::MAX_LENGTH),
                self::string('end_date', FuzzyDate::MAX_LENGTH, true),
                Column::editor()->setUnquotedName('sort_key')->setTypeName(Types::BIGINT)->create(),
                self::string('thread', Rules::MAX_ID_LENGTH, true),
                Column::editor()->setUnquotedName('summary')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
                self::string('url', Rules::MAX_URL_LENGTH, true),
                self::string('place_id', Rules::MAX_ID_LENGTH, true),
                self::string('place_label', Rules::MAX_TITLE_LENGTH, true),
                Column::editor()->setUnquotedName('latitude')->setTypeName(Types::FLOAT)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('longitude')->setTypeName(Types::FLOAT)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('timeline', 'id')->create())
            ->setIndexes(Index::editor()->setUnquotedName($table.'_order')->setUnquotedColumnNames('timeline', 'sort_key')->create())
            ->create())->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function string(string $name, int $length, bool $nullable = false, bool $binary = false): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$nullable);

        if ($binary) {
            $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return $column->create();
    }
}
