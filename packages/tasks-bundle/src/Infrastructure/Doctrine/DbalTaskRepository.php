<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use JsonException;
use Override;
use Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface;
use Phil\TasksBundle\Domain\Exception\ConcurrentChange;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\ChecklistItem;
use Phil\TasksBundle\Domain\ValueObject\Column;
use Phil\TasksBundle\Domain\ValueObject\Link;
use Phil\TasksBundle\Domain\ValueObject\Target;
use Throwable;

/**
 * The boards and their tasks in four tables of a DBAL connection. A write of a board or a task is conditional on its
 * revision — `… WHERE id = ? AND revision = ?` — and raises it; a task's rows of assignees and links are written again
 * in the same transaction. The listings sort and filter in SQL on indexed columns. Nothing is cached between calls.
 */
final readonly class DbalTaskRepository implements TaskRepositoryInterface
{
    private const array BOARD_TYPES = [
        'id' => Types::STRING,
        'team' => Types::STRING,
        'name' => Types::STRING,
        'name_key' => Types::STRING,
        'timezone' => Types::STRING,
        'columns' => Types::TEXT,
        'created_by' => Types::STRING,
        'created_at' => Types::DATETIME_UTC_IMMUTABLE,
        'archived_at' => Types::DATETIME_UTC_IMMUTABLE,
        'revision' => Types::INTEGER,
    ];

    private const array TASK_TYPES = [
        'id' => Types::STRING,
        'board_id' => Types::STRING,
        'column_id' => Types::STRING,
        'position' => Types::INTEGER,
        'title' => Types::STRING,
        'description' => Types::TEXT,
        'due_at' => Types::DATETIME_UTC_IMMUTABLE,
        'rule' => Types::STRING,
        'repeat_from' => Types::DATETIME_UTC_IMMUTABLE,
        'assignees' => Types::TEXT,
        'links' => Types::TEXT,
        'items' => Types::TEXT,
        'created_by' => Types::STRING,
        'created_at' => Types::DATETIME_UTC_IMMUTABLE,
        'completed_at' => Types::DATETIME_UTC_IMMUTABLE,
        'revision' => Types::INTEGER,
    ];

    /** How an instant is written in the JSON columns. */
    private const string INSTANT = 'Y-m-d\TH:i:s\Z';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        $this->connection->beginTransaction();

        try {
            $result = $work();
            $this->connection->commit();
        } catch (Throwable $throwable) {
            $this->connection->rollBack();

            throw $throwable;
        }

        return $result;
    }

    #[Override]
    public function board(string $id): ?Board
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.TaskTables::BOARDS.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->boardOf($row);
    }

    #[Override]
    public function insertBoard(Board $board): void
    {
        $this->connection->insert(TaskTables::BOARDS, $this->boardColumns($board, $board->revision()), self::BOARD_TYPES);
    }

    #[Override]
    public function updateBoard(Board $board): void
    {
        $columns = $this->boardColumns($board, $board->revision() + 1);
        unset($columns['id'], $columns['team'], $columns['created_at']);

        if (1 !== $this->connection->update(TaskTables::BOARDS, $columns, ['id' => $board->id(), 'revision' => $board->revision()], self::BOARD_TYPES)) {
            throw ConcurrentChange::of('board', $board->id());
        }

        $board->revisionSaved();
    }

    #[Override]
    public function boards(string $team, bool $archived): array
    {
        return array_map($this->boardOf(...), $this->connection->fetchAllAssociative(
            'SELECT * FROM '.TaskTables::BOARDS.' WHERE team = ? AND archived_at IS '.($archived ? 'NOT ' : '').'NULL ORDER BY name_key, id',
            [$team],
        ));
    }

    #[Override]
    public function countBoards(string $team): int
    {
        return $this->int($this->connection->fetchOne('SELECT COUNT(*) FROM '.TaskTables::BOARDS.' WHERE team = ?', [$team]));
    }

    #[Override]
    public function task(string $id): ?Task
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.TaskTables::TASKS.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->taskOf($row);
    }

    #[Override]
    public function insertTask(Task $task): void
    {
        $this->transactional(function () use ($task): void {
            $this->connection->insert(TaskTables::TASKS, $this->taskColumns($task, $task->revision()), self::TASK_TYPES);
            $this->index($task);
        });
    }

    #[Override]
    public function updateTask(Task $task): void
    {
        $this->transactional(function () use ($task): void {
            $columns = $this->taskColumns($task, $task->revision() + 1);
            unset($columns['id'], $columns['board_id'], $columns['created_at']);

            if (1 !== $this->connection->update(TaskTables::TASKS, $columns, ['id' => $task->id(), 'revision' => $task->revision()], self::TASK_TYPES)) {
                throw ConcurrentChange::of('task', $task->id());
            }

            $this->index($task);
        });

        $task->revisionSaved();
    }

    /**
     * One `UPDATE` by task, without the rows of its assignees and links, which a move does not change.
     */
    #[Override]
    public function updatePlaces(array $tasks): void
    {
        foreach ($tasks as $task) {
            $changed = $this->connection->executeStatement(
                'UPDATE '.TaskTables::TASKS.' SET column_id = ?, position = ?, revision = revision + 1 WHERE id = ? AND revision = ?',
                [$task->columnId(), $task->position(), $task->id(), $task->revision()],
            );

            if (1 !== $changed) {
                throw ConcurrentChange::of('task', $task->id());
            }

            $task->revisionSaved();
        }
    }

    #[Override]
    public function removeTask(Task $task): void
    {
        $this->transactional(function () use ($task): void {
            $this->connection->delete(TaskTables::ASSIGNEES, ['task_id' => $task->id()]);
            $this->connection->delete(TaskTables::LINKS, ['task_id' => $task->id()]);
            $this->connection->delete(TaskTables::TASKS, ['id' => $task->id()]);
        });
    }

    #[Override]
    public function tasks(string $boardId): array
    {
        return $this->tasksOf('SELECT * FROM '.TaskTables::TASKS.' WHERE board_id = ? ORDER BY column_id, position, id', [$boardId]);
    }

    #[Override]
    public function column(string $boardId, string $columnId): array
    {
        return $this->tasksOf('SELECT * FROM '.TaskTables::TASKS.' WHERE board_id = ? AND column_id = ? ORDER BY position, id', [$boardId, $columnId]);
    }

    #[Override]
    public function countTasks(string $boardId): int
    {
        return $this->int($this->connection->fetchOne('SELECT COUNT(*) FROM '.TaskTables::TASKS.' WHERE board_id = ?', [$boardId]));
    }

    #[Override]
    public function countColumn(string $boardId, string $columnId): int
    {
        return $this->int($this->connection->fetchOne('SELECT COUNT(*) FROM '.TaskTables::TASKS.' WHERE board_id = ? AND column_id = ?', [$boardId, $columnId]));
    }

    #[Override]
    public function dueBetween(string $boardId, DateTimeImmutable $from, DateTimeImmutable $to, int $limit): array
    {
        return $this->tasksOf(
            $this->limit('SELECT * FROM '.TaskTables::TASKS.' WHERE board_id = ? AND due_at >= ? AND due_at < ? ORDER BY due_at, id', $limit),
            [$boardId, $from, $to],
            [Types::STRING, Types::DATETIME_UTC_IMMUTABLE, Types::DATETIME_UTC_IMMUTABLE],
        );
    }

    /**
     * The tasks due come first, by due date: `CASE` sorts them the same on every platform, where `NULL` comes first on
     * some and last on others.
     */
    #[Override]
    public function assignedTo(string $member, bool $completed, int $limit, int $offset): array
    {
        return $this->tasksOf(
            $this->limit(
                'SELECT t.* FROM '.TaskTables::TASKS.' t INNER JOIN '.TaskTables::ASSIGNEES.' a ON a.task_id = t.id WHERE a.member = ? AND t.completed_at IS '.($completed ? 'NOT ' : '').'NULL'
                .' ORDER BY CASE WHEN t.due_at IS NULL THEN 1 ELSE 0 END, t.due_at, t.id',
                $limit,
                $offset,
            ),
            [$member],
        );
    }

    #[Override]
    public function linkedTo(Target $target, ?string $after, int $limit): array
    {
        return $this->tasksOf(
            $this->limit(
                'SELECT t.* FROM '.TaskTables::TASKS.' t INNER JOIN '.TaskTables::LINKS.' l ON l.task_id = t.id WHERE l.target_type = ? AND l.target_id = ? AND l.task_id > ? ORDER BY l.task_id',
                $limit,
            ),
            [$target->type, $target->id, (string) $after],
        );
    }

    #[Override]
    public function involving(string $member, ?string $after, int $limit): array
    {
        return $this->tasksOf(
            $this->limit(
                'SELECT * FROM '.TaskTables::TASKS.' WHERE id > ? AND (created_by = ? OR id IN (SELECT task_id FROM '.TaskTables::ASSIGNEES.' WHERE member = ?)) ORDER BY id',
                $limit,
            ),
            [(string) $after, $member, $member],
        );
    }

    #[Override]
    public function boardsCreatedBy(string $member, ?string $after, int $limit): array
    {
        return array_map($this->boardOf(...), $this->connection->fetchAllAssociative(
            $this->limit('SELECT * FROM '.TaskTables::BOARDS.' WHERE created_by = ? AND id > ? ORDER BY id', $limit),
            [$member, (string) $after],
        ));
    }

    /**
     * Writes again the rows of the task's assignees and links.
     */
    private function index(Task $task): void
    {
        $this->connection->delete(TaskTables::ASSIGNEES, ['task_id' => $task->id()]);
        $this->connection->delete(TaskTables::LINKS, ['task_id' => $task->id()]);

        foreach (array_keys($task->assignees()) as $member) {
            $this->connection->insert(TaskTables::ASSIGNEES, ['task_id' => $task->id(), 'member' => $member]);
        }

        foreach ($task->links() as $link) {
            $this->connection->insert(TaskTables::LINKS, ['task_id' => $task->id(), 'target_type' => $link->target->type, 'target_id' => $link->target->id]);
        }
    }

    private function limit(string $sql, int $limit, int $offset = 0): string
    {
        return $this->connection->getDatabasePlatform()->modifyLimitQuery($sql, $limit, $offset);
    }

    /**
     * @param list<mixed>  $parameters
     * @param list<string> $types
     *
     * @return list<Task>
     */
    private function tasksOf(string $sql, array $parameters, array $types = []): array
    {
        return array_map($this->taskOf(...), $this->connection->fetchAllAssociative($sql, $parameters, $types));
    }

    /**
     * @return array<string, mixed>
     */
    private function boardColumns(Board $board, int $revision): array
    {
        return [
            'id' => $board->id(),
            'team' => $board->team(),
            'name' => $board->name(),
            'name_key' => mb_strtolower($board->name()),
            'timezone' => $board->timezone(),
            'columns' => $this->encode(array_map(static fn (Column $column): array => ['id' => $column->id, 'name' => $column->name, 'wip' => $column->wipLimit, 'done' => $column->done], $board->columns())),
            'created_by' => $board->createdBy(),
            'created_at' => $board->createdAt(),
            'archived_at' => $board->archivedAt(),
            'revision' => $revision,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function taskColumns(Task $task, int $revision): array
    {
        return [
            'id' => $task->id(),
            'board_id' => $task->boardId(),
            'column_id' => $task->columnId(),
            'position' => $task->position(),
            'title' => $task->title(),
            'description' => $task->description(),
            'due_at' => $task->dueAt(),
            'rule' => $task->rule(),
            'repeat_from' => $task->repeatFrom(),
            'assignees' => $this->encode((object) array_map($this->written(...), $task->assignees())),
            'links' => $this->encode(array_map(fn (Link $link): array => ['type' => $link->target->type, 'id' => $link->target->id, 'label' => $link->label, 'removed' => $this->written($link->removedAt)], $task->links())),
            'items' => $this->encode(array_map(fn (ChecklistItem $item): array => ['label' => $item->label, 'done' => $this->written($item->doneAt)], $task->items())),
            'created_by' => $task->createdBy(),
            'created_at' => $task->createdAt(),
            'completed_at' => $task->completedAt(),
            'revision' => $revision,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function boardOf(array $row): Board
    {
        return Board::restore(
            $this->string($row['id']),
            $this->string($row['team']),
            $this->string($row['name']),
            $this->string($row['timezone']),
            array_map(fn (mixed $column): Column => new Column(
                $this->string($this->field($column, 'id')),
                $this->string($this->field($column, 'name')),
                $this->nullableInt($this->field($column, 'wip')),
                true === $this->field($column, 'done'),
            ), $this->decodeList($row['columns'])),
            $this->nullableString($row['created_by']),
            $this->instant($row['created_at']),
            $this->nullableInstant($row['archived_at']),
            $this->int($row['revision']),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function taskOf(array $row): Task
    {
        return Task::restore(
            $this->string($row['id']),
            $this->string($row['board_id']),
            $this->string($row['column_id']),
            $this->int($row['position']),
            $this->string($row['title']),
            $this->string($row['description']),
            $this->nullableInstant($row['due_at']),
            $this->nullableString($row['rule']),
            $this->nullableInstant($row['repeat_from']),
            array_map($this->read(...), $this->decode($row['assignees'])),
            array_map(fn (mixed $link): Link => new Link(
                new Target($this->string($this->field($link, 'type')), $this->string($this->field($link, 'id'))),
                $this->string($this->field($link, 'label')),
                $this->read($this->field($link, 'removed')),
            ), $this->decodeList($row['links'])),
            array_map(fn (mixed $item): ChecklistItem => new ChecklistItem(
                $this->string($this->field($item, 'label')),
                $this->read($this->field($item, 'done')),
            ), $this->decodeList($row['items'])),
            $this->nullableString($row['created_by']),
            $this->instant($row['created_at']),
            $this->nullableInstant($row['completed_at']),
            $this->int($row['revision']),
        );
    }

    private function written(?DateTimeImmutable $at): ?string
    {
        return $at?->setTimezone(new DateTimeZone('UTC'))->format(self::INSTANT);
    }

    private function read(mixed $value): ?DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }

        $at = DateTimeImmutable::createFromFormat(self::INSTANT, $this->string($value), new DateTimeZone('UTC'));

        return $at instanceof DateTimeImmutable ? $at : throw InvalidTask::because('A stored instant is not one.');
    }

    private function instant(mixed $value): DateTimeImmutable
    {
        return $this->nullableInstant($value) ?? throw InvalidTask::because('A stored instant is not one.');
    }

    private function nullableInstant(mixed $value): ?DateTimeImmutable
    {
        $instant = $this->connection->convertToPHPValue($value, Types::DATETIME_UTC_IMMUTABLE);

        return null === $instant || $instant instanceof DateTimeImmutable ? $instant : throw InvalidTask::because('A stored instant is not one.');
    }

    /**
     * @param array<array-key, mixed>|object $value
     */
    private function encode(array|object $value): string
    {
        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decode(mixed $value): array
    {
        try {
            $decoded = json_decode($this->string($value), true, 3, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $decoded = null;
        }

        return \is_array($decoded) ? $decoded : throw InvalidTask::because('A stored list is not JSON.');
    }

    /**
     * @return list<mixed>
     */
    private function decodeList(mixed $value): array
    {
        $decoded = $this->decode($value);

        return array_is_list($decoded) ? $decoded : throw InvalidTask::because('A stored list is not JSON.');
    }

    private function field(mixed $object, string $key): mixed
    {
        return \is_array($object) && \array_key_exists($key, $object) ? $object[$key] : throw InvalidTask::because(\sprintf('A stored object has no "%s".', $key));
    }

    private function string(mixed $value): string
    {
        return \is_string($value) ? $value : throw InvalidTask::because('A stored column holds a text.');
    }

    private function nullableString(mixed $value): ?string
    {
        return null === $value ? null : $this->string($value);
    }

    private function int(mixed $value): int
    {
        $int = filter_var($value, \FILTER_VALIDATE_INT);

        return \is_int($int) ? $int : throw InvalidTask::because('A stored column holds a whole number.');
    }

    private function nullableInt(mixed $value): ?int
    {
        return null === $value ? null : $this->int($value);
    }
}
