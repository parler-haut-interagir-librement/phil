<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;
use Phil\UserBlocks\Identifier;
use Phil\UserBlocksBundle\Application\Exception\StoredBlockUnreadable;

/**
 * The tables of the bundle, under a prefix: `<prefix>restriction`, one row per measure a member holds on a target,
 * `<prefix>filter`, one row per keyword filter, its definition in JSON, `<prefix>instance_block`, one row per measure
 * of the instance, and `<prefix>instance_lift`, one row per member who lifted one for themselves. Instants are kept in
 * UTC, to the second.
 *
 * Each table numbers its rows in the order they are first saved: a measure or a filter replaced keeps its place. The
 * restrictions are found by owner and target — a unique index — and by target alone, for the recipients of a
 * notification the author blocks and the erasure of a member; both tables are indexed on the moment their rows end,
 * for the purge.
 *
 * **Keys compare byte by byte.** On MySQL and MariaDB, the owner, the target and the identifier of a filter are stored
 * in `utf8mb4` with the `utf8mb4_bin` collation, where a server's default would read `Member-7` as `member-7`.
 * PostgreSQL's default collations are deterministic and SQLite compares bytes: their columns keep the default.
 */
final class UserBlocksTables
{
    public const string DEFAULT_PREFIX = 'phil_user_blocks_';

    public const string PREFIX_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/D';

    /** A target as the table keeps it: its kind, `:`, then its value — `domain:example.com`. */
    public const int TARGET_LENGTH = 7 + Identifier::MAX_DOMAIN_LENGTH;

    /** A ULID in base 32. */
    public const int FILTER_ID_LENGTH = 26;

    private const string FORMAT = 'Y-m-d H:i:s';

    private function __construct()
    {
    }

    /**
     * @return non-empty-string
     */
    public static function restrictions(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'restriction';
    }

    /**
     * @return non-empty-string
     */
    public static function filters(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'filter';
    }

    /**
     * @return non-empty-string
     */
    public static function instanceBlocks(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'instance_block';
    }

    /**
     * @return non-empty-string
     */
    public static function instanceLifts(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'instance_lift';
    }

    /**
     * The schema with the tables added, each when it is not there yet.
     */
    public static function configure(Schema $schema, string $prefix = self::DEFAULT_PREFIX, ?AbstractPlatform $platform = null): Schema
    {
        $binary = $platform instanceof AbstractMySQLPlatform;
        $restrictions = self::restrictions($prefix);
        $filters = self::filters($prefix);

        if (!$schema->hasTable($restrictions)) {
            $schema = $schema->edit()->addTable(Table::editor()
                ->setUnquotedName($restrictions)
                ->setColumns(
                    self::number(),
                    self::string('owner', Identifier::MAX_MEMBER_LENGTH, $binary),
                    self::string('target', self::TARGET_LENGTH, $binary),
                    self::string('level', 16),
                    self::instant('since'),
                    self::instant('ends_at', true),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->setIndexes(
                    self::index($restrictions.'_unique', ['owner', 'target'], true),
                    self::index($restrictions.'_target', ['target']),
                    self::index($restrictions.'_ends_at', ['ends_at']),
                )
                ->create())->create();
        }

        if (!$schema->hasTable($filters)) {
            $schema = $schema->edit()->addTable(Table::editor()
                ->setUnquotedName($filters)
                ->setColumns(
                    self::number(),
                    self::string('owner', Identifier::MAX_MEMBER_LENGTH, $binary),
                    self::string('filter_id', self::FILTER_ID_LENGTH, $binary),
                    Column::editor()->setUnquotedName('definition')->setTypeName(Types::TEXT)->create(),
                    self::instant('since'),
                    self::instant('ends_at', true),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->setIndexes(
                    self::index($filters.'_unique', ['owner', 'filter_id'], true),
                    self::index($filters.'_ends_at', ['ends_at']),
                )
                ->create())->create();
        }

        return self::configureInstance($schema, $prefix, $binary);
    }

    /**
     * An instant as the tables keep it: UTC, to the second.
     */
    public static function write(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    /**
     * An instant read back from a table, in UTC.
     *
     * @throws StoredBlockUnreadable when the value is not an instant the bundle writes
     */
    public static function read(mixed $value, string $table, string $column): DateTimeImmutable
    {
        if (\is_string($value)) {
            $instant = DateTimeImmutable::createFromFormat(self::FORMAT, substr($value, 0, 19), new DateTimeZone('UTC'));

            if ($instant instanceof DateTimeImmutable) {
                return $instant;
            }
        }

        throw StoredBlockUnreadable::column($table, $column);
    }

    private static function configureInstance(Schema $schema, string $prefix, bool $binary): Schema
    {
        $blocks = self::instanceBlocks($prefix);
        $lifts = self::instanceLifts($prefix);

        if (!$schema->hasTable($blocks)) {
            $schema = $schema->edit()->addTable(Table::editor()
                ->setUnquotedName($blocks)
                ->setColumns(
                    self::number(),
                    self::string('target', self::TARGET_LENGTH, $binary),
                    self::string('level', 16),
                    self::instant('since'),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->setIndexes(self::index($blocks.'_unique', ['target'], true))
                ->create())->create();
        }

        if (!$schema->hasTable($lifts)) {
            $schema = $schema->edit()->addTable(Table::editor()
                ->setUnquotedName($lifts)
                ->setColumns(
                    self::number(),
                    self::string('member', Identifier::MAX_MEMBER_LENGTH, $binary),
                    self::string('target', self::TARGET_LENGTH, $binary),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->setIndexes(
                    self::index($lifts.'_unique', ['member', 'target'], true),
                    self::index($lifts.'_target', ['target']),
                )
                ->create())->create();
        }

        return $schema;
    }

    private static function checked(string $prefix): string
    {
        if (1 !== preg_match(self::PREFIX_PATTERN, $prefix)) {
            throw new InvalidArgumentException('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_".');
        }

        return $prefix;
    }

    private static function number(): Column
    {
        return Column::editor()->setUnquotedName('id')->setTypeName(Types::BIGINT)->setAutoincrement(true)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function string(string $name, int $length, bool $binary = false): Column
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
    private static function instant(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(!$nullable)->create();
    }

    /**
     * @param non-empty-string       $name
     * @param list<non-empty-string> $columns
     */
    private static function index(string $name, array $columns, bool $unique = false): Index
    {
        $index = Index::editor()->setUnquotedName($name)->setUnquotedColumnNames(...$columns);

        if ($unique) {
            $index->setType(IndexType::UNIQUE);
        }

        return $index->create();
    }
}
