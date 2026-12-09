<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Phil\TasksBundle\Domain\Identifier;

/**
 * The bundle's tables, their instants in `datetime_utc_immutable` columns:
 *
 * - the boards, by identifier, listed by team and name, with their columns in JSON and the revision every write
 *   compares and raises;
 * - the tasks, by identifier, listed by board, column and place, or by board and due date, with their assignees, links
 *   and checklist in JSON, and their revision;
 * - the assignees of each task, one row per task and member, so that a member's tasks are found without reading the
 *   others;
 * - the links of each task, one row per task and target, so that the tasks of a target are found the same way.
 *
 * The last two are indexes the repository keeps in step with the JSON of the tasks, in the same transaction. On MySQL
 * and MariaDB the keys and identifiers are stored with the `utf8mb4_bin` collation, so that they compare byte by byte,
 * as PostgreSQL and SQLite compare them.
 */
final class TaskTables
{
    public const string BOARDS = 'phil_tasks_boards';

    public const string TASKS = 'phil_tasks_tasks';

    public const string ASSIGNEES = 'phil_tasks_assignees';

    public const string LINKS = 'phil_tasks_links';

    public const array ALL = [self::BOARDS, self::TASKS, self::ASSIGNEES, self::LINKS];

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
            self::BOARDS => self::table(self::BOARDS, [
                self::string('id', 26, $binary),
                self::string('team', Identifier::MAX_TEAM_LENGTH, $binary),
                self::string('name', Identifier::MAX_BOARD_NAME_LENGTH, false),
                self::string('name_key', Identifier::MAX_BOARD_NAME_LENGTH, $binary),
                self::string('timezone', Identifier::MAX_TIMEZONE_LENGTH, $binary),
                self::text('columns'),
                self::string('created_by', Identifier::MAX_MEMBER_LENGTH, $binary, true),
                self::instant('created_at'),
                self::instant('archived_at', true),
                self::integer('revision'),
            ], ['id'], ['team' => ['team', 'name_key'], 'author' => ['created_by']]),
            self::TASKS => self::table(self::TASKS, [
                self::string('id', 26, $binary),
                self::string('board_id', 26, $binary),
                self::string('column_id', 26, $binary),
                self::integer('position'),
                self::string('title', Identifier::MAX_TITLE_LENGTH, false),
                self::text('description'),
                self::instant('due_at', true),
                self::string('rule', Identifier::MAX_RULE_LENGTH, $binary, true),
                self::instant('repeat_from', true),
                self::text('assignees'),
                self::text('links'),
                self::text('items'),
                self::string('created_by', Identifier::MAX_MEMBER_LENGTH, $binary, true),
                self::instant('created_at'),
                self::instant('completed_at', true),
                self::integer('revision'),
            ], ['id'], ['column' => ['board_id', 'column_id', 'position'], 'due' => ['board_id', 'due_at'], 'author' => ['created_by']]),
            self::ASSIGNEES => self::table(self::ASSIGNEES, [
                self::string('task_id', 26, $binary),
                self::string('member', Identifier::MAX_MEMBER_LENGTH, $binary),
            ], ['task_id', 'member'], ['member' => ['member', 'task_id']]),
            self::LINKS => self::table(self::LINKS, [
                self::string('task_id', 26, $binary),
                self::string('target_type', Identifier::MAX_TYPE_LENGTH, $binary),
                self::string('target_id', Identifier::MAX_TARGET_ID_LENGTH, $binary),
            ], ['task_id', 'target_type', 'target_id'], ['target' => ['target_type', 'target_id', 'task_id']]),
        ];
    }

    /**
     * @param non-empty-string                                $name
     * @param list<Column>                                    $columns
     * @param non-empty-list<non-empty-string>                $primary
     * @param array<non-empty-string, list<non-empty-string>> $indexes
     */
    private static function table(string $name, array $columns, array $primary, array $indexes): Table
    {
        $built = [];

        foreach ($indexes as $suffix => $indexed) {
            $built[] = Index::editor()->setUnquotedName($name.'_'.$suffix)->setUnquotedColumnNames(...$indexed)->create();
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
