<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Infrastructure\Doctrine;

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
use Phil\Listings\ListingKind;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\ModerationReason;
use Phil\Listings\Title;
use Phil\MatchmakingBundle\Domain\ContactExchange;

/**
 * The four tables of the bundle, under a prefix: `<prefix>listing`, the searches for partners with the acceptance
 * mode their author chose; `<prefix>response`, the responses phil/listings counts; `<prefix>response_record`, what
 * matchmaking keeps of each response; `<prefix>contact_exchange`, the exchanges of contacts. Instants are kept in UTC,
 * to the second; criteria and reporters in JSON.
 *
 * A search is found by kind, status and folded area, newest publication first, and by kind, status and expiry for the
 * sweep; a record by status and deadline for the sweep, by author and decision for the response time; an exchange by
 * the pair of its members — a unique index, one exchange per pair — and by each member.
 *
 * **Keys compare byte by byte.** On MySQL and MariaDB, the identifiers and the folded area are stored in `utf8mb4`
 * with the `utf8mb4_bin` collation, where a server's default would read `Member-7` as `member-7`. PostgreSQL's
 * default collations are deterministic and SQLite compares bytes: their columns keep the default.
 */
final class MatchmakingTables
{
    public const string DEFAULT_PREFIX = 'phil_matchmaking_';

    public const string PREFIX_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/D';

    /** Case folding may turn one character into three: "ﬃ" folds to "ffi". */
    public const int AREA_KEY_LENGTH = 3 * Location::MAX_AREA_LENGTH;

    /** Two member identifiers and the separator between them. */
    public const int PAIR_LENGTH = 2 * MemberId::MAX_LENGTH + 1;

    private const int IDENTIFIER_LENGTH = 64;

    private const int STATUS_LENGTH = 16;

    private function __construct()
    {
    }

    /**
     * @return non-empty-string
     */
    public static function listings(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'listing';
    }

    /**
     * @return non-empty-string
     */
    public static function responses(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'response';
    }

    /**
     * @return non-empty-string
     */
    public static function records(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'response_record';
    }

    /**
     * @return non-empty-string
     */
    public static function exchanges(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'contact_exchange';
    }

    /**
     * Adds the four tables to the schema, each when it is not there yet.
     */
    public static function configure(Schema $schema, string $prefix = self::DEFAULT_PREFIX, ?AbstractPlatform $platform = null): Schema
    {
        $binary = $platform instanceof AbstractMySQLPlatform;
        $listings = self::listings($prefix);
        $responses = self::responses($prefix);
        $records = self::records($prefix);
        $exchanges = self::exchanges($prefix);

        $schema = self::add($schema, $listings, [
            self::string('id', self::IDENTIFIER_LENGTH, $binary),
            self::string('kind', ListingKind::MAX_LENGTH, $binary),
            self::string('author', MemberId::MAX_LENGTH, $binary),
            self::string('title', Title::MAX_LENGTH),
            self::text('criteria'),
            self::string('area', Location::MAX_AREA_LENGTH, false, true),
            self::string('area_key', self::AREA_KEY_LENGTH, $binary, true),
            self::string('exact', Location::MAX_EXACT_LENGTH, false, true),
            self::integer('minimum_age', true),
            self::string('status', self::STATUS_LENGTH),
            self::instant('created_at'),
            self::instant('published_at', true),
            self::instant('expires_at', true),
            self::integer('extensions'),
            self::instant('reminded_at', true),
            self::text('reporters'),
            self::string('moderation_reason', ModerationReason::MAX_LENGTH, false, true),
            self::string('acceptance', self::STATUS_LENGTH, false, true),
        ], [
            self::index($listings.'_visible', ['kind', 'status', 'area_key', 'published_at']),
            self::index($listings.'_expiry', ['kind', 'status', 'expires_at']),
        ]);

        $schema = self::add($schema, $responses, [
            self::string('id', self::IDENTIFIER_LENGTH, $binary),
            self::string('listing', self::IDENTIFIER_LENGTH, $binary),
            self::string('respondent', MemberId::MAX_LENGTH, $binary),
            self::string('status', self::STATUS_LENGTH),
            self::instant('sent_at'),
            self::instant('decided_at', true),
        ], [
            self::index($responses.'_open', ['listing', 'respondent', 'status']),
        ]);

        $schema = self::add($schema, $records, [
            self::string('id', self::IDENTIFIER_LENGTH, $binary),
            self::string('listing', self::IDENTIFIER_LENGTH, $binary),
            self::string('author', MemberId::MAX_LENGTH, $binary),
            self::string('respondent', MemberId::MAX_LENGTH, $binary),
            self::string('status', self::STATUS_LENGTH),
            self::instant('sent_at'),
            self::instant('answer_by', true),
            self::instant('decided_at', true),
            self::string('decline_reason', self::STATUS_LENGTH, false, true),
            self::string('attendance', self::STATUS_LENGTH, false, true),
        ], [
            self::index($records.'_overdue', ['status', 'answer_by']),
            self::index($records.'_decisions', ['author', 'decided_at']),
        ]);

        return self::add($schema, $exchanges, [
            self::string('id', self::IDENTIFIER_LENGTH, $binary),
            self::string('offerer', MemberId::MAX_LENGTH, $binary),
            self::string('scanner', MemberId::MAX_LENGTH, $binary),
            self::string('pair', self::PAIR_LENGTH, $binary),
            self::instant('exchanged_at'),
            self::string('offerer_note', ContactExchange::MAX_NOTE_LENGTH, false, true),
            self::string('scanner_note', ContactExchange::MAX_NOTE_LENGTH, false, true),
        ], [
            self::index($exchanges.'_pair', ['pair'], true),
            self::index($exchanges.'_offerer', ['offerer']),
            self::index($exchanges.'_scanner', ['scanner']),
        ]);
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
     * @param list<Column>     $columns the first one is the key
     * @param list<Index>      $indexes
     */
    private static function add(Schema $schema, string $name, array $columns, array $indexes): Schema
    {
        if ($schema->hasTable($name)) {
            return $schema;
        }

        return $schema->edit()->addTable(Table::editor()
            ->setUnquotedName($name)
            ->setColumns(...$columns)
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(...$indexes)
            ->create())->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function string(string $name, int $length, bool $binary = false, bool $nullable = false): Column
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
    private static function text(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->create();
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
