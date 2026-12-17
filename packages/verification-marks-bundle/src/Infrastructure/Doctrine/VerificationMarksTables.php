<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Phil\VerificationMarks\DomainName;
use Phil\VerificationMarks\Identifier;
use Phil\VerificationMarks\VerificationMarks;
use Phil\VerificationMarks\WebAddress;

/**
 * The two tables of the marks: the marks, standing and revoked, one row each, and the domain challenges still waiting
 * for their proof, one per subject and domain. Instants are `datetime_utc_immutable` columns.
 *
 * `standing_key` holds a digest of the subject, the kind and the claim while the mark stands and null once it is
 * revoked: its unique index keeps one standing mark per claim even when two requests give it at once, since every
 * platform lets a unique index hold many nulls, and a digest keeps the index short whatever the length of the claim.
 * `standing_slot` holds, while the mark stands, one of the `MAX_STANDING_MARKS` places of its subject, 0 to 49: the unique
 * index on the subject and the place keeps the subject to fifty standing marks even when requests give them at once,
 * which a count read before the insert cannot. A challenge is found by its expiry, for the purge. On
 * MySQL and MariaDB the text columns are stored with the `utf8mb4_bin` collation, so that they compare byte by byte, as
 * PostgreSQL and SQLite compare them.
 */
final class VerificationMarksTables
{
    public const string MARKS = 'phil_verification_marks';

    public const string CHALLENGES = 'phil_verification_challenges';

    /** How many places a subject has for its standing marks, numbered from 0. */
    public const int SLOTS = VerificationMarks::MAX_STANDING_MARKS;

    /** The longest claim or proof: an address, longer than a domain, a statement or the key of an organization. */
    public const int CLAIM_LENGTH = WebAddress::MAX_LENGTH;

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
        $changed = false;

        if (!$schema->hasTable(self::MARKS)) {
            $editor->addTable(self::marks($binary));
            $changed = true;
        }

        if (!$schema->hasTable(self::CHALLENGES)) {
            $editor->addTable(self::challenges($binary));
            $changed = true;
        }

        return $changed ? $editor->create() : $schema;
    }

    private static function marks(bool $binary): Table
    {
        $member = Identifier::MAX_MEMBER_LENGTH;

        return Table::editor()
            ->setUnquotedName(self::MARKS)
            ->setColumns(
                self::string('id', 26, $binary),
                self::string('subject_type', 32, $binary),
                self::string('subject_id', $member, $binary),
                self::string('kind', 16, $binary),
                self::string('claim', self::CLAIM_LENGTH, $binary),
                self::string('standing_key', 64, $binary, true),
                Column::editor()->setUnquotedName('standing_slot')->setTypeName(Types::SMALLINT)->setNotNull(false)->create(),
                self::string('issuer', $member, $binary, true),
                self::instant('issued_at'),
                self::instant('checked_at'),
                self::string('proof', self::CLAIM_LENGTH, $binary, true),
                self::instant('revoked_at', true),
                self::string('revoked_by', $member, $binary, true),
                Column::editor()->setUnquotedName('revocation_reason')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                self::index(self::MARKS, 'standing', ['standing_key'], true),
                self::index(self::MARKS, 'slot', ['subject_type', 'subject_id', 'standing_slot'], true),
                self::index(self::MARKS, 'subject', ['subject_type', 'subject_id', 'issued_at']),
                self::index(self::MARKS, 'kind', ['kind', 'revoked_at']),
                self::index(self::MARKS, 'checked', ['kind', 'checked_at']),
                self::index(self::MARKS, 'issuer', ['issuer']),
                self::index(self::MARKS, 'revoked_by', ['revoked_by']),
            )
            ->create();
    }

    private static function challenges(bool $binary): Table
    {
        return Table::editor()
            ->setUnquotedName(self::CHALLENGES)
            ->setColumns(
                self::string('subject_type', 32, $binary),
                self::string('subject_id', Identifier::MAX_MEMBER_LENGTH, $binary),
                self::string('domain', DomainName::MAX_LENGTH, $binary),
                self::string('name', 40, $binary),
                self::string('token', 32, $binary),
                self::instant('started_at'),
                self::instant('expires_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('subject_type', 'subject_id', 'domain')->create())
            ->setIndexes(self::index(self::CHALLENGES, 'expires', ['expires_at']))
            ->create();
    }

    /**
     * @param non-empty-string                 $table
     * @param non-empty-string                 $suffix
     * @param non-empty-list<non-empty-string> $columns
     */
    private static function index(string $table, string $suffix, array $columns, bool $unique = false): Index
    {
        return Index::editor()
            ->setUnquotedName($table.'_'.$suffix)
            ->setType($unique ? IndexType::UNIQUE : IndexType::REGULAR)
            ->setUnquotedColumnNames(...$columns)
            ->create();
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
    private static function instant(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::DATETIME_UTC_IMMUTABLE)->setNotNull(!$nullable)->create();
    }
}
