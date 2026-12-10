<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Infrastructure\Doctrine;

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
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\Identifier;
use Phil\EasyRead\Level;
use Phil\EasyRead\Text;
use Phil\EasyReadBundle\Application\Exception\StoredVersionUnreadable;

/**
 * The two tables of the bundle, under a prefix: `<prefix>version`, one row per version, and `<prefix>review`, the
 * reviews of each version's current round, in the order they were given. Instants are kept in UTC, to the second.
 *
 * **One validated version per content item, level and locale.** The column `validated_slot` holds, for a validated
 * version only, the SHA-256 of its content item, level and locale, under a unique index: a second validated version of
 * the same slot is refused by the database, whatever process saves it. The other versions leave it null, which a
 * unique index admits many times on every platform.
 *
 * **Identifiers compare byte by byte.** On MySQL and MariaDB, the content item, the members and the fingerprint are
 * stored in `utf8mb4` with the `utf8mb4_bin` collation, where a server's default would read `Page-7` as `page-7`.
 * PostgreSQL's default collations are deterministic and SQLite compares bytes: their columns keep the default.
 */
final class EasyReadTables
{
    public const string DEFAULT_PREFIX = 'phil_easy_read_';

    public const string PREFIX_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/D';

    /**
     * The length of the longest body in bytes, four per character, so that MySQL gives the text a MEDIUMTEXT.
     */
    private const int BODY_BYTES = 4 * Text::MAX_BODY;

    private const string FORMAT = 'Y-m-d H:i:s';

    private function __construct()
    {
    }

    /**
     * @return non-empty-string
     */
    public static function versions(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'version';
    }

    /**
     * @return non-empty-string
     */
    public static function reviews(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'review';
    }

    /**
     * What `validated_slot` holds for a validated version of that content item at that level in that locale.
     */
    public static function slot(ContentRef $content, Level $level, string $locale): string
    {
        return hash('sha256', $content->key()."\n".$level->value."\n".$locale);
    }

    /**
     * Adds both tables to the schema, each when it is not there yet.
     */
    public static function configure(Schema $schema, string $prefix = self::DEFAULT_PREFIX, ?AbstractPlatform $platform = null): Schema
    {
        $binary = $platform instanceof AbstractMySQLPlatform;
        $versions = self::versions($prefix);
        $reviews = self::reviews($prefix);

        if (!$schema->hasTable($versions)) {
            $schema = $schema->edit()->addTable(Table::editor()
                ->setUnquotedName($versions)
                ->setColumns(
                    self::string('id', 26),
                    self::string('content_type', 32, binary: $binary),
                    self::string('content_id', Identifier::MAX_MEMBER_LENGTH, binary: $binary),
                    self::string('level', 16),
                    self::string('locale', 35),
                    self::string('audience', Text::MAX_LINE),
                    self::text('barriers'),
                    self::text('body', self::BODY_BYTES),
                    self::string('source_fingerprint', 128, binary: $binary),
                    self::string('author', Identifier::MAX_MEMBER_LENGTH, true, $binary),
                    self::string('revised_by', Identifier::MAX_MEMBER_LENGTH, true, $binary),
                    self::string('disclosure', Text::MAX_LINE, true),
                    self::string('status', 16),
                    self::instant('created_at'),
                    self::instant('updated_at'),
                    self::text('justifications'),
                    self::string('withdrawn_by', Identifier::MAX_MEMBER_LENGTH, true, $binary),
                    self::string('withdrawal_reason', Text::MAX_LINE, true),
                    self::string('validated_slot', 64, true),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->setIndexes(
                    Index::editor()->setUnquotedName($versions.'_content')->setUnquotedColumnNames('content_type', 'content_id', 'created_at')->create(),
                    Index::editor()->setUnquotedName($versions.'_slot')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('validated_slot')->create(),
                    Index::editor()->setUnquotedName($versions.'_author')->setUnquotedColumnNames('author')->create(),
                    Index::editor()->setUnquotedName($versions.'_revised_by')->setUnquotedColumnNames('revised_by')->create(),
                    Index::editor()->setUnquotedName($versions.'_withdrawn_by')->setUnquotedColumnNames('withdrawn_by')->create(),
                )
                ->create())->create();
        }

        if (!$schema->hasTable($reviews)) {
            $schema = $schema->edit()->addTable(Table::editor()
                ->setUnquotedName($reviews)
                ->setColumns(
                    self::string('version_id', 26),
                    Column::editor()->setUnquotedName('position')->setTypeName(Types::SMALLINT)->create(),
                    self::string('reviewer', Identifier::MAX_MEMBER_LENGTH, true, $binary),
                    self::string('role', 16),
                    Column::editor()->setUnquotedName('approved')->setTypeName(Types::BOOLEAN)->create(),
                    self::string('comment', Text::MAX_LINE, true),
                    self::instant('reviewed_at'),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('version_id', 'position')->create())
                ->setIndexes(Index::editor()->setUnquotedName($reviews.'_reviewer')->setUnquotedColumnNames('reviewer')->create())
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
     * @throws StoredVersionUnreadable when the value is not an instant the bundle writes
     */
    public static function read(mixed $value, string $table, string $column): DateTimeImmutable
    {
        if (\is_string($value)) {
            $instant = DateTimeImmutable::createFromFormat(self::FORMAT, substr($value, 0, 19), new DateTimeZone('UTC'));

            if ($instant instanceof DateTimeImmutable) {
                return $instant;
            }
        }

        throw StoredVersionUnreadable::column($table, $column);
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
     * A text column; a length past 65 535 bytes gives a MEDIUMTEXT on MySQL, where a TEXT would cut a long body.
     *
     * @param non-empty-string $name
     */
    private static function text(string $name, int $length = self::BODY_BYTES): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setLength($length)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function instant(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::DATETIME_IMMUTABLE)->create();
    }
}
