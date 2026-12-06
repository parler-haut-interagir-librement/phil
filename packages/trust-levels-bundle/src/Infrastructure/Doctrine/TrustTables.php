<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;
use Phil\TrustLevels\Identifier;
use Phil\TrustLevelsBundle\Application\Exception\StoredTrustUnreadable;

/**
 * The two tables of the bundle, under a prefix: `<prefix>member`, where each member stands, and `<prefix>pseudonym`,
 * who wears each pseudonym in each context. Instants are kept in UTC, to the second.
 *
 * **Keys compare byte by byte.** On MySQL and MariaDB, the member, the context and the handle are stored in `utf8mb4`
 * with the `utf8mb4_bin` collation, where a server's default would read `Member-7` as `member-7`. PostgreSQL's
 * default collations are deterministic and SQLite compares bytes: their columns keep the default.
 */
final class TrustTables
{
    public const string DEFAULT_PREFIX = 'phil_trust_';

    public const string PREFIX_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/D';

    private const string FORMAT = 'Y-m-d H:i:s';

    private function __construct()
    {
    }

    /**
     * @return non-empty-string
     */
    public static function members(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'member';
    }

    /**
     * @return non-empty-string
     */
    public static function pseudonyms(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'pseudonym';
    }

    /**
     * Adds both tables to the schema, each when it is not there yet.
     */
    public static function configure(Schema $schema, string $prefix = self::DEFAULT_PREFIX, ?AbstractPlatform $platform = null): Schema
    {
        $binary = $platform instanceof AbstractMySQLPlatform;
        $members = self::members($prefix);
        $pseudonyms = self::pseudonyms($prefix);

        if (!$schema->hasTable($members)) {
            $schema = $schema->edit()->addTable(Table::editor()
                ->setUnquotedName($members)
                ->setColumns(
                    self::string('member', Identifier::MAX_MEMBER_LENGTH, binary: $binary),
                    self::string('level', Identifier::MAX_NAME_LENGTH),
                    self::instant('since'),
                    self::instant('failing_since', true),
                    self::string('pin_kind', 16, true),
                    self::string('pin_level', Identifier::MAX_NAME_LENGTH, true),
                    self::string('pin_by', Identifier::MAX_MEMBER_LENGTH, true),
                    self::string('pin_reason', Identifier::MAX_REASON_LENGTH, true),
                    self::instant('pin_at', true),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('member')->create())
                ->create())->create();
        }

        if (!$schema->hasTable($pseudonyms)) {
            $schema = $schema->edit()->addTable(Table::editor()
                ->setUnquotedName($pseudonyms)
                ->setColumns(
                    self::string('context', Identifier::MAX_CONTEXT_LENGTH, binary: $binary),
                    self::string('handle', 22, binary: $binary),
                    self::string('member', Identifier::MAX_MEMBER_LENGTH, binary: $binary),
                    self::instant('since'),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('context', 'handle')->create())
                ->setIndexes(Index::editor()->setUnquotedName($pseudonyms.'_member')->setUnquotedColumnNames('member')->create())
                ->create())->create();
        }

        return $schema;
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
     * @throws StoredTrustUnreadable when the value is not an instant the bundle writes
     */
    public static function read(mixed $value, string $table, string $column): DateTimeImmutable
    {
        if (\is_string($value)) {
            $instant = DateTimeImmutable::createFromFormat(self::FORMAT, substr($value, 0, 19), new DateTimeZone('UTC'));

            if ($instant instanceof DateTimeImmutable) {
                return $instant;
            }
        }

        throw StoredTrustUnreadable::column($table, $column);
    }

    private static function checked(string $prefix): string
    {
        if (1 !== preg_match(self::PREFIX_PATTERN, $prefix)) {
            throw new InvalidArgumentException('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_".');
        }

        return $prefix;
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

    /**
     * @param non-empty-string $name
     */
    private static function instant(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(!$nullable)->create();
    }
}
