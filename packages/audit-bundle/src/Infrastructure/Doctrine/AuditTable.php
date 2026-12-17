<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Phil\AuditBundle\Domain\Chain\Transaction;

/**
 * The table of the trail: one row per place in a segment, never updated. The database role that writes it should be
 * allowed to insert and select only. Its facts are columns of their own, each indexed with the key of the order rows
 * are read in — instant, segment, sequence —, so that the log is read by actor, action, record or tenant, a page at a
 * time, without scanning it or sorting it.
 *
 * The tenant, the actor and the record's identifier compare byte by byte: they take the binary collation of MySQL and
 * MariaDB (`utf8mb4_bin`) and the `C` collation of PostgreSQL, so that the rows of `acme` are never read for `ACME`
 * or `acmé`, as a server's default collation (`utf8mb4_0900_ai_ci`) would read them. SQLite compares them byte by
 * byte already.
 *
 * The transaction is not a fact: it stays in the payload, under the row hash. MySQL, MariaDB and PostgreSQL derive its
 * column from the payload, so that it is never written apart from what the hash covers, and index it to read the rows
 * of one unit of work.
 */
final class AuditTable
{
    public const string NAME = 'phil_audit_row';

    /** The table of the feeds' places: one row per feed and segment, the sequence of the last row sent. */
    public const string FEED = 'phil_audit_feed';

    /**
     * The escapes PostgreSQL cannot decode, as a regular expression of its own: `\u0000`, a high surrogate without its
     * low one, a low surrogate without its high one.
     */
    private const string UNDECODABLE = '\\\\u0000|\\\\u[dD][89abAB][0-9a-fA-F]{2}(?!\\\\u[dD][c-fC-F])|(?<!\\\\u[dD][89abAB][0-9a-fA-F]{2})\\\\u[dD][c-fC-F]';

    /** The column the database derives from the payload's {@see Transaction::FIELD}. */
    public const string TRANSACTION = 'transaction_id';

    /**
     * Adds the trail's table and the feeds' table to the schema, each when it is not there yet, for the platform that
     * will create them.
     */
    public static function configure(Schema $schema, AbstractPlatform $platform): Schema
    {
        $binary = self::binaryCollation($platform);

        if (!$schema->hasTable(self::FEED)) {
            $schema = $schema->edit()->addTable(Table::editor()
                ->setUnquotedName(self::FEED)
                ->setColumns(
                    self::string('feed', 64),
                    self::string('segment', 64),
                    Column::editor()->setUnquotedName('sequence')->setTypeName(Types::BIGINT)->create(),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('feed', 'segment')->create())
                ->create())->create();
        }

        if ($schema->hasTable(self::NAME)) {
            return $schema;
        }

        $transaction = self::transactionDefinition($platform);
        $table = Table::editor()
            ->setUnquotedName(self::NAME)
            ->setColumns(
                self::string('segment', 64),
                Column::editor()->setUnquotedName('sequence')->setTypeName(Types::BIGINT)->create(),
                self::string('kind', 16),
                // As text, to the microsecond: the hash covers the instant exactly, and a date type would round it.
                self::string('recorded_at', 27, true),
                self::string('serialization_version', 32),
                Column::editor()->setUnquotedName('payload')->setTypeName(Types::TEXT)->create(),
                self::string('previous_hash', 64, true),
                self::string('hash', 64, true),
                self::nullable('action', 64),
                self::nullable('actor', 128, $binary),
                self::nullable('subject_type', 64),
                self::nullable('subject_id', 128, $binary),
                self::nullable('tenant', 255, $binary),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('segment', 'sequence')->create())
            ->setIndexes(
                self::index('recorded', 'recorded_at', 'segment', 'sequence'),
                self::index('actor', 'actor', 'recorded_at', 'segment', 'sequence'),
                self::index('action', 'action', 'recorded_at', 'segment', 'sequence'),
                self::index('subject', 'subject_type', 'subject_id', 'recorded_at', 'segment', 'sequence'),
                self::index('tenant', 'tenant', 'recorded_at', 'segment', 'sequence'),
            );

        if (null !== $transaction) {
            $table->addColumn(self::nullable(self::TRANSACTION, 64, $binary)->edit()->setColumnDefinition($transaction)->create())
                ->addIndex(self::index('transaction', self::TRANSACTION, 'recorded_at', 'segment', 'sequence'));
        }

        return $schema->edit()->addTable($table->create())->create();
    }

    /**
     * The SQL that reads the payload's transaction on that platform: the member when the payload is a JSON object and
     * the member a string {@see Transaction::PATTERN} could match, `NULL` otherwise, so that a payload in another
     * encoding is still written. `null` on a platform the bundle does not read it on.
     *
     * @return non-empty-string|null
     */
    public static function transactionExpression(AbstractPlatform $platform): ?string
    {
        $member = '$.'.Transaction::FIELD;

        return match (true) {
            $platform instanceof AbstractMySQLPlatform => \sprintf(
                "CASE WHEN JSON_VALID(payload) THEN CASE WHEN JSON_TYPE(JSON_EXTRACT(payload, '%1\$s')) = 'STRING' AND CHAR_LENGTH(JSON_UNQUOTE(JSON_EXTRACT(payload, '%1\$s'))) <= 64 THEN JSON_UNQUOTE(JSON_EXTRACT(payload, '%1\$s')) END END",
                $member,
            ),
            // `->` decodes every escape of the object, and fails on `\u0000` and on a lone surrogate, which no text holds:
            // such a payload names no transaction here, rather than refusing the row. The member is taken only when its
            // JSON text needs no escape.
            $platform instanceof PostgreSQLPlatform => \sprintf(
                "CASE WHEN payload IS JSON OBJECT AND payload !~ '%2\$s' THEN CASE WHEN (payload::json -> '%1\$s')::text ~ '^\"[A-Za-z0-9._:-]{1,64}\"$' THEN payload::json ->> '%1\$s' END END",
                Transaction::FIELD,
                self::UNDECODABLE,
            ),
            $platform instanceof SQLitePlatform => \sprintf(
                "CASE WHEN json_valid(payload) THEN CASE WHEN json_type(payload, '%1\$s') = 'text' AND length(json_extract(payload, '%1\$s')) <= 64 THEN json_extract(payload, '%1\$s') END END",
                $member,
            ),
            default => null,
        };
    }

    /**
     * The declaration of the transaction's column: virtual on MySQL and MariaDB, stored on PostgreSQL, which cannot
     * index a virtual one. `null` elsewhere — SQLite hides a generated column from the schema it reads back, and every
     * comparison would rebuild the table —: the reader filters on {@see self::transactionExpression()} there.
     *
     * @return non-empty-string|null
     */
    public static function transactionDefinition(AbstractPlatform $platform): ?string
    {
        $expression = self::transactionExpression($platform);

        return match (true) {
            $platform instanceof AbstractMySQLPlatform => \sprintf('VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin GENERATED ALWAYS AS (%s) VIRTUAL', $expression),
            $platform instanceof PostgreSQLPlatform => \sprintf('VARCHAR(64) COLLATE "C" GENERATED ALWAYS AS (%s) STORED', $expression),
            default => null,
        };
    }

    /**
     * The collation that compares text byte by byte on that platform; `null` where the default one does.
     *
     * @return non-empty-string|null
     */
    public static function binaryCollation(AbstractPlatform $platform): ?string
    {
        return match (true) {
            $platform instanceof AbstractMySQLPlatform => 'utf8mb4_bin',
            $platform instanceof PostgreSQLPlatform => 'C',
            default => null,
        };
    }

    /**
     * @param non-empty-string      $name
     * @param non-empty-string|null $collation
     */
    private static function nullable(string $name, int $length, ?string $collation = null): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(false);

        if (null !== $collation) {
            $column->setCollation($collation);
        }

        return $column->create();
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string $first
     * @param non-empty-string ...$others
     */
    private static function index(string $name, string $first, string ...$others): Index
    {
        return Index::editor()->setUnquotedName(self::NAME.'_'.$name)->setUnquotedColumnNames($first, ...$others)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function string(string $name, int $length, bool $fixed = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setFixed($fixed)->create();
    }
}
