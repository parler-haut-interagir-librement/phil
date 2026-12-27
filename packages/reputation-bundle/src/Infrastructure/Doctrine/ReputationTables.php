<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;
use Phil\Reputation\Identifier;
use Phil\ReputationBundle\Application\Exception\StoredEntryUnreadable;

/**
 * The table of the bundle, `<prefix>entry`: one row per recognition, correction or "not helpful". No total is kept.
 * Instants are in UTC, to the second; `position` gives the order of the entries of a same second.
 *
 * On MySQL and MariaDB, the identifiers use a binary collation that does not pad, where a server's default would read
 * `Member-7` as `member-7`, and `utf8mb4_bin` a trailing space as none: `utf8mb4_0900_bin`, of MySQL 8.0.17 or later, or
 * `utf8mb4_nopad_bin` on MariaDB. PostgreSQL and SQLite compare them byte by byte already.
 */
final class ReputationTables
{
    public const string DEFAULT_PREFIX = 'phil_reputation_';

    public const string PREFIX_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/D';

    private const string FORMAT = 'Y-m-d H:i:s';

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
     * Adds the table to the schema when it is not there yet.
     */
    public static function configure(Schema $schema, string $prefix = self::DEFAULT_PREFIX, ?AbstractPlatform $platform = null): Schema
    {
        $table = self::entries($prefix);

        if ($schema->hasTable($table)) {
            return $schema;
        }

        $collation = match (true) {
            $platform instanceof MariaDBPlatform => 'utf8mb4_nopad_bin',
            $platform instanceof AbstractMySQLPlatform => 'utf8mb4_0900_bin',
            default => null,
        };

        return $schema->edit()->addTable(Table::editor()
            ->setUnquotedName($table)
            ->setColumns(
                Column::editor()->setUnquotedName('position')->setTypeName(Types::BIGINT)->setAutoincrement(true)->create(),
                self::string('entry_id', 64, collation: $collation),
                self::string('entry_type', 16),
                self::string('member', Identifier::MAX_MEMBER_LENGTH, collation: $collation),
                Column::editor()->setUnquotedName('points')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('capped')->setTypeName(Types::SMALLINT)->create(),
                self::string('given_by', Identifier::MAX_MEMBER_LENGTH, collation: $collation),
                Column::editor()->setUnquotedName('recorded_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
                self::string('ledger_day', 10),
                Column::editor()->setUnquotedName('annulled')->setTypeName(Types::SMALLINT)->create(),
                self::string('kind', Identifier::MAX_NAME_LENGTH, true),
                self::string('subject', Identifier::MAX_SUBJECT_LENGTH, true, $collation),
                self::string('reason', Identifier::MAX_REASON_LENGTH, true),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('position')->create())
            // An index rather than a constraint, which Doctrine reads back as an index: every diff would then drop it.
            ->setIndexes(
                Index::editor()->setUnquotedName($table.'_id')->setUnquotedColumnNames('entry_id')->setType(IndexType::UNIQUE)->create(),
                Index::editor()->setUnquotedName($table.'_member')->setUnquotedColumnNames('member', 'recorded_at')->create(),
                Index::editor()->setUnquotedName($table.'_given')->setUnquotedColumnNames('given_by', 'member', 'ledger_day')->create(),
                Index::editor()->setUnquotedName($table.'_annulled')->setUnquotedColumnNames('annulled', 'ledger_day')->create(),
            )
            ->create())->create();
    }

    public static function write(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    /**
     * @throws StoredEntryUnreadable when the value is not an instant the bundle writes
     */
    public static function read(mixed $value, string $table, string $column): DateTimeImmutable
    {
        $instant = \is_string($value) ? DateTimeImmutable::createFromFormat(self::FORMAT, substr($value, 0, 19), new DateTimeZone('UTC')) : null;

        return $instant instanceof DateTimeImmutable ? $instant : throw StoredEntryUnreadable::column($table, $column);
    }

    /**
     * @param non-empty-string      $name
     * @param positive-int          $length
     * @param non-empty-string|null $collation
     */
    private static function string(string $name, int $length, bool $nullable = false, ?string $collation = null): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$nullable);

        return (null === $collation ? $column : $column->setCharset('utf8mb4')->setCollation($collation))->create();
    }
}
