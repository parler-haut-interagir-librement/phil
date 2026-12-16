<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Phil\ElectionsBundle\Domain\Identifier;

/**
 * The bundle's tables, their instants in `datetime_utc_immutable` columns:
 *
 * - the elections, by identifier, with the instant their next phase begins, indexed so that the runner finds the
 *   elections due without reading the others, and the revision every write compares and raises;
 * - the candidacies, by identifier, one per member and election (unique), listed by election in the order they were
 *   submitted;
 * - the journals, a line per decision, keyed by the election, the revision its write gave the election and the order
 *   of the decision within that write: only one write gives a revision, so two never claim the same line.
 *
 * On MySQL and MariaDB the keys and identifiers are stored with the `utf8mb4_bin` collation, so that they compare byte
 * by byte, as PostgreSQL and SQLite compare them.
 */
final class ElectionTables
{
    public const string ELECTIONS = 'phil_elections_elections';

    public const string CANDIDACIES = 'phil_elections_candidacies';

    public const string DECISIONS = 'phil_elections_decisions';

    public const array ALL = [self::ELECTIONS, self::CANDIDACIES, self::DECISIONS];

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
            self::ELECTIONS => self::table(self::ELECTIONS, [
                self::string('id', 26, $binary),
                self::string('scope', Identifier::MAX_SCOPE_LENGTH, $binary),
                self::string('title', Identifier::MAX_TITLE_LENGTH, false),
                self::text('description', true),
                self::integer('seats'),
                self::text('questions'),
                self::boolean('anonymous'),
                self::string('phase', 16, $binary),
                self::string('poll_id', 36, $binary, true),
                self::string('primary_poll_id', 36, $binary, true),
                self::boolean('primary_skipped'),
                self::text('elected'),
                self::boolean('acclaimed'),
                self::text('cancel_reason', true),
                self::instant('nominations_open_at'),
                self::instant('nominations_close_at'),
                self::instant('voting_opens_at'),
                self::instant('voting_closes_at'),
                self::instant('primary_opens_at', true),
                self::integer('finalists', true),
                self::instant('next_phase_at', true),
                self::string('created_by', Identifier::MAX_MEMBER_LENGTH, $binary),
                self::instant('created_at'),
                self::instant('updated_at'),
                self::integer('revision'),
            ], ['id'], ['scope' => ['scope', 'created_at'], 'due' => ['next_phase_at'], 'author' => ['created_by']]),
            self::CANDIDACIES => self::table(self::CANDIDACIES, [
                self::string('id', 26, $binary),
                self::string('election_id', 26, $binary),
                self::string('member', Identifier::MAX_MEMBER_LENGTH, $binary),
                self::string('name', Identifier::MAX_NAME_LENGTH, false),
                self::text('statement', true),
                self::text('answers'),
                self::string('state', 16, $binary),
                self::text('reason', true),
                self::instant('created_at'),
                self::instant('updated_at'),
            ], ['id'], ['election' => ['election_id', 'created_at'], 'member' => ['member']], ['stands' => ['election_id', 'member']]),
            self::DECISIONS => self::table(self::DECISIONS, [
                self::string('election_id', 26, $binary),
                self::integer('revision'),
                self::integer('line'),
                self::string('kind', 32, $binary),
                self::string('role', 16, $binary),
                self::string('actor', Identifier::MAX_MEMBER_LENGTH, $binary, true),
                self::string('candidacy_id', 26, $binary, true),
                self::text('note', true),
                self::instant('decided_at'),
            ], ['election_id', 'revision', 'line'], ['actor' => ['actor']]),
        ];
    }

    /**
     * @param non-empty-string                                $name
     * @param list<Column>                                    $columns
     * @param non-empty-list<non-empty-string>                $primary
     * @param array<non-empty-string, list<non-empty-string>> $indexes
     * @param array<non-empty-string, list<non-empty-string>> $unique
     */
    private static function table(string $name, array $columns, array $primary, array $indexes = [], array $unique = []): Table
    {
        $built = [];

        foreach ($indexes as $suffix => $indexed) {
            $built[] = Index::editor()->setUnquotedName($name.'_'.$suffix)->setUnquotedColumnNames(...$indexed)->create();
        }

        foreach ($unique as $suffix => $indexed) {
            $built[] = Index::editor()->setUnquotedName($name.'_'.$suffix)->setType(IndexType::UNIQUE)->setUnquotedColumnNames(...$indexed)->create();
        }

        return Table::editor()
            ->setUnquotedName($name)
            ->setColumns(...$columns)
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames(...$primary)->create())
            ->setIndexes(...$built)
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
    private static function integer(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setNotNull(!$nullable)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function boolean(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::BOOLEAN)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function text(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setNotNull(!$nullable)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function instant(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::DATETIME_UTC_IMMUTABLE)->setNotNull(!$nullable)->create();
    }
}
