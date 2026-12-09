<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\TasksBundle\Domain\Exception\ConcurrentChange;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\Target;

/**
 * Where the boards and their tasks are kept. Nothing is cached between calls: each read answers what is stored. A
 * write of a board or a task is conditional on the revision it was read at, raises it, and throws ConcurrentChange,
 * writing nothing, when another write went first.
 */
interface TaskRepositoryInterface
{
    /**
     * Runs the work as one unit: every write it makes is saved together, or none when it throws.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transactional(callable $work): mixed;

    public function board(string $id): ?Board;

    public function insertBoard(Board $board): void;

    /**
     * @throws ConcurrentChange when the board changed since it was read
     */
    public function updateBoard(Board $board): void;

    /**
     * The team's boards, archived or not, by name whatever its case, then by identifier.
     *
     * @return list<Board>
     */
    public function boards(string $team, bool $archived): array;

    /** How many boards the team keeps, archived ones included. */
    public function countBoards(string $team): int;

    public function task(string $id): ?Task;

    public function insertTask(Task $task): void;

    /**
     * @throws ConcurrentChange when the task changed since it was read
     */
    public function updateTask(Task $task): void;

    /**
     * Writes the column and the place of each task only, each conditional on its revision, which it raises: the
     * renumbering of a column, within the transaction of the move.
     *
     * @param list<Task> $tasks
     *
     * @throws ConcurrentChange when a task changed since it was read
     */
    public function updatePlaces(array $tasks): void;

    public function removeTask(Task $task): void;

    /**
     * Every task of the board, by column, then by place in the column, then by identifier.
     *
     * @return list<Task>
     */
    public function tasks(string $boardId): array;

    /**
     * The tasks of a column, by place, then by identifier.
     *
     * @return list<Task>
     */
    public function column(string $boardId, string $columnId): array;

    public function countTasks(string $boardId): int;

    public function countColumn(string $boardId, string $columnId): int;

    /**
     * The tasks of the board due from a moment, included, to another, excluded, the earliest first, then by
     * identifier.
     *
     * @return list<Task>
     */
    public function dueBetween(string $boardId, DateTimeImmutable $from, DateTimeImmutable $to, int $limit): array;

    /**
     * The tasks the member is assigned to, done or not, those due first by due date, then those without one, then by
     * identifier.
     *
     * @return list<Task>
     */
    public function assignedTo(string $member, bool $completed, int $limit, int $offset): array;

    /**
     * The tasks linked to the target, by identifier, after the one given.
     *
     * @return list<Task>
     */
    public function linkedTo(Target $target, ?string $after, int $limit): array;

    /**
     * The tasks the member is assigned to or created, by identifier, after the one given: for an access request or
     * an erasure.
     *
     * @return list<Task>
     */
    public function involving(string $member, ?string $after, int $limit): array;

    /**
     * The boards the member created, by identifier, after the one given: for an access request or an erasure.
     *
     * @return list<Board>
     */
    public function boardsCreatedBy(string $member, ?string $after, int $limit): array;
}
