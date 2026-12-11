<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The bundle's tables, their instants in `datetime_utc_immutable` columns:
 *
 * - the versions of the questions and of the stimuli, by identifier and number, each as the fields of the exchange
 *   format — the key refuses a version written twice;
 * - the assessments, by identifier, and the accommodations of their people;
 * - the attempts, each as the fields of the stored attempt, with its assessment, its person, its number among the
 *   person's attempts (unique with them), its deadline, its end and the revision a write compares apart.
 *
 * On MySQL and MariaDB the keys and identifiers are stored with the `utf8mb4_bin` collation, so that they compare byte
 * by byte, as PostgreSQL and SQLite compare them.
 */
final class AssessmentTables
{
    public const string QUESTIONS = 'phil_assessment_questions';

    public const string STIMULI = 'phil_assessment_stimuli';

    public const string ASSESSMENTS = 'phil_assessment_assessments';

    public const string ACCOMMODATIONS = 'phil_assessment_accommodations';

    public const string ATTEMPTS = 'phil_assessment_attempts';

    public const array ALL = [self::QUESTIONS, self::STIMULI, self::ASSESSMENTS, self::ACCOMMODATIONS, self::ATTEMPTS];

    private const int KEY = 64;

    private const int PERSON = 191;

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
            self::QUESTIONS => self::table(self::QUESTIONS, [
                self::string('question_id', self::KEY, $binary),
                self::integer('version'),
                self::string('question_type', 32, $binary),
                self::text('definition'),
                self::instant('created_at'),
            ], ['question_id', 'version']),
            self::STIMULI => self::table(self::STIMULI, [
                self::string('stimulus_id', self::KEY, $binary),
                self::integer('version'),
                self::text('definition'),
                self::instant('created_at'),
            ], ['stimulus_id', 'version']),
            self::ASSESSMENTS => self::table(self::ASSESSMENTS, [
                self::string('assessment_id', self::KEY, $binary),
                self::text('definition'),
                self::instant('updated_at'),
            ], ['assessment_id']),
            self::ACCOMMODATIONS => self::table(self::ACCOMMODATIONS, [
                self::string('assessment_id', self::KEY, $binary),
                self::string('person', self::PERSON, $binary),
                self::integer('extra_seconds'),
                self::integer('extra_tries'),
            ], ['assessment_id', 'person'], ['person' => ['person']]),
            self::ATTEMPTS => self::table(self::ATTEMPTS, [
                self::string('id', 36, $binary),
                self::string('assessment_id', self::KEY, $binary),
                self::string('person', self::PERSON, $binary),
                self::integer('sequence'),
                self::integer('revision'),
                self::text('state'),
                self::instant('started_at'),
                self::instant('deadline', true),
                self::instant('ended_at', true),
                self::string('end_reason', 32, $binary, true),
            ], ['id'], ['person' => ['person'], 'ended' => ['assessment_id', 'ended_at']], ['taken' => ['assessment_id', 'person', 'sequence']]),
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
    private static function integer(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->create();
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
    private static function instant(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::DATETIME_UTC_IMMUTABLE)->setNotNull(!$nullable)->create();
    }
}
