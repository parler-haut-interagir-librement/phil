<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Application;

use ArrayObject;
use DateTimeImmutable;
use Phil\TasksBundle\Application\Contract\TeamPolicyInterface;
use Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface;
use Phil\TasksBundle\Domain\Event\AssigneeFinished;
use Phil\TasksBundle\Domain\Event\TaskAssigned;
use Phil\TasksBundle\Domain\Event\TaskCompleted;
use Phil\TasksBundle\Domain\Event\TaskCreated;
use Phil\TasksBundle\Domain\Event\TaskMoved;
use Phil\TasksBundle\Domain\Event\TaskRecurred;
use Phil\TasksBundle\Domain\Event\TaskRemoved;
use Phil\TasksBundle\Domain\Event\TaskReopened;
use Phil\TasksBundle\Domain\Event\TaskUnassigned;
use Phil\TasksBundle\Domain\Exception\ColumnNotFound;
use Phil\TasksBundle\Domain\Exception\ConcurrentChange;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Exception\LimitReached;
use Phil\TasksBundle\Domain\Exception\NotAllowed;
use Phil\TasksBundle\Domain\Exception\TaskNotFound;
use Phil\TasksBundle\Domain\Identifier;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\Column;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * The tasks of a team's boards, worked on by those who belong to the team: created in a column, moved from one column
 * to another under their work-in-progress limits, assigned, finished by each assignee, completed, reopened, repeated.
 *
 * A task that enters a done column is completed, and one completed goes to the board's first done column; a task
 * shared by several assignees is completed once every one of them has finished their share. When a repeating task is
 * completed, its next occurrence is created at the bottom of the board's first open column, and the task done stops
 * repeating. Each change runs in one transaction that first writes the board, so that two changes of the same board
 * never interleave; the loser throws ConcurrentChange. The events are dispatched once the transaction is saved.
 */
final readonly class Tasks
{
    public const int DEFAULT_MAX_TASKS = 1_000;

    public const int MAX_TASKS = 10_000;

    private Access $access;

    public function __construct(
        private TaskRepositoryInterface $repository,
        TeamPolicyInterface $policy,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private int $maxTasks = self::DEFAULT_MAX_TASKS,
    ) {
        if ($maxTasks < 1 || $maxTasks > self::MAX_TASKS) {
            throw InvalidTask::because(\sprintf('A board holds 1 to %d tasks at most.', self::MAX_TASKS));
        }

        $this->access = new Access($repository, $policy);
    }

    /**
     * Creates a task at the bottom of a column, the board's first open column when null; one created in a done column
     * is completed.
     *
     * @throws InvalidTask  when the board is archived
     * @throws LimitReached when the board holds as many tasks as allowed, or the column is at its limit
     */
    public function create(string $member, string $boardId, string $title, ?string $columnId = null, string $description = '', ?DateTimeImmutable $dueAt = null): Task
    {
        return $this->run(function (ArrayObject $events) use ($member, $boardId, $title, $columnId, $description, $dueAt): Task {
            $board = $this->access->board($member, $boardId);

            if ($board->isArchived()) {
                throw InvalidTask::because('An archived board takes no new task.');
            }

            $column = null === $columnId ? $board->openColumn() : $board->column($columnId);
            $this->lock($board);

            if ($this->repository->countTasks($board->id()) >= $this->maxTasks) {
                throw LimitReached::tasks($this->maxTasks);
            }

            $this->makeRoom($board, $column);
            $now = $this->clock->now();
            $task = new Task(new Ulid()->toBase32(), $board->id(), $column->id, $title, Identifier::member($member), $now);
            $task->place($column->id, $this->repository->countColumn($board->id(), $column->id));
            $task->describe($description);
            $task->schedule($dueAt);

            if ($column->done) {
                $task->complete($now);
            }

            $this->repository->insertTask($task);
            $events[] = new TaskCreated($task->id(), $board->id(), $member);

            return $task;
        });
    }

    /**
     * @throws TaskNotFound when there is no such task, or the member does not see its board
     */
    public function get(string $member, string $taskId): Task
    {
        return $this->access->task($member, $taskId)[0];
    }

    /**
     * Gives the task a new title and description.
     *
     * @throws ConcurrentChange when the task changed since it was read
     */
    public function edit(string $member, string $taskId, string $title, string $description = ''): Task
    {
        return $this->change($member, $taskId, static function (Task $task) use ($title, $description): void {
            $task->retitle($title);
            $task->describe($description);
        });
    }

    /**
     * Sets the due date, or takes it away when null; a repeating task keeps one.
     */
    public function schedule(string $member, string $taskId, ?DateTimeImmutable $dueAt): Task
    {
        return $this->change($member, $taskId, static fn (Task $task) => $task->schedule($dueAt));
    }

    /**
     * Repeats the task by an RFC 5545 rule — `FREQ=WEEKLY;BYDAY=MO`, `FREQ=MONTHLY;BYMONTHDAY=1;COUNT=12` —, counted
     * from its due date on the board's wall clock, or stops the repeat when null.
     *
     * @throws InvalidTask when the task has no due date, or the rule is not one phil/recurrence reads
     */
    public function repeat(string $member, string $taskId, ?string $rule): Task
    {
        return $this->change($member, $taskId, static function (Task $task, Board $board) use ($rule): void {
            $task->repeat(null === $rule ? null : Repeats::rule($rule, $board), $task->dueAt());
        });
    }

    /**
     * Moves the task to a place, from 0, in a column of its board, the bottom when past the end. A task that enters a
     * done column is completed; a task completed that leaves the done columns for an open one is reopened.
     *
     * @throws ColumnNotFound when the board has no such column
     * @throws LimitReached   when the column is at its work-in-progress limit
     */
    public function move(string $member, string $taskId, string $columnId, int $position): Task
    {
        if ($position < 0) {
            throw InvalidTask::because('A place in a column starts at 0.');
        }

        return $this->run(function (ArrayObject $events) use ($member, $taskId, $columnId, $position): Task {
            [$task, $board] = $this->access->task($member, $taskId);
            $from = $board->column($task->columnId());
            $to = $board->column($columnId);
            $this->lock($board);

            if ($from->id !== $to->id) {
                $this->makeRoom($board, $to);
            }

            $others = array_filter($this->repository->column($board->id(), $to->id), static fn (Task $other): bool => $other->id() !== $task->id());
            array_splice($others, min($position, \count($others)), 0, [$task]);
            $this->renumber($others, $to->id, $task);

            if ($from->id !== $to->id) {
                $this->renumber($this->repository->column($board->id(), $from->id), $from->id, $task);
                $events[] = new TaskMoved($task->id(), $board->id(), $from->id, $to->id, $member);
            }

            if ($to->done && !$task->isCompleted()) {
                $this->close($task, $board, $member, $events);
            } elseif (!$to->done && $from->done && $task->isCompleted()) {
                $task->reopen();
                $events[] = new TaskReopened($task->id(), $board->id(), $member);
            }

            $this->repository->updateTask($task);

            return $task;
        });
    }

    /**
     * Assigns the task to a member of the board's team; assigning them again changes nothing.
     *
     * @throws NotAllowed when the assignee does not belong to the team
     */
    public function assign(string $member, string $taskId, string $assignee): Task
    {
        return $this->run(function (ArrayObject $events) use ($member, $taskId, $assignee): Task {
            [$task, $board] = $this->access->task($member, $taskId);

            if (!$this->access->sees($assignee, $board->team())) {
                throw NotAllowed::because('A task is assigned to a member of its team.');
            }

            if ($task->assign($assignee)) {
                $this->repository->updateTask($task);
                $events[] = new TaskAssigned($task->id(), $board->id(), $assignee, $member);
            }

            return $task;
        });
    }

    /**
     * Takes an assignee off the task; when every one left has finished, the task is completed.
     */
    public function unassign(string $member, string $taskId, string $assignee): Task
    {
        return $this->run(function (ArrayObject $events) use ($member, $taskId, $assignee): Task {
            [$task, $board] = $this->access->task($member, $taskId);

            if ($task->unassign($assignee)) {
                $events[] = new TaskUnassigned($task->id(), $board->id(), $assignee, $member);

                if ($task->isFinishedByAll() && !$task->isCompleted()) {
                    $this->lock($board);
                    $this->close($task, $board, $member, $events);
                }

                $this->repository->updateTask($task);
            }

            return $task;
        });
    }

    /**
     * Saves that the member finished their share of the task; once every assignee has, the task is completed.
     *
     * @throws InvalidTask when the member is not assigned to the task
     */
    public function finish(string $member, string $taskId): Task
    {
        return $this->run(function (ArrayObject $events) use ($member, $taskId): Task {
            [$task, $board] = $this->access->task($member, $taskId);

            if ($task->finish($member, $this->clock->now())) {
                $events[] = new AssigneeFinished($task->id(), $board->id(), $member);

                if ($task->isFinishedByAll() && !$task->isCompleted()) {
                    $this->lock($board);
                    $this->close($task, $board, $member, $events);
                }

                $this->repository->updateTask($task);
            }

            return $task;
        });
    }

    /**
     * Completes the task, whoever finished their share: it goes to the board's first done column, and a repeating
     * task has its next occurrence created. A task already done stays as it is.
     */
    public function complete(string $member, string $taskId): Task
    {
        return $this->run(function (ArrayObject $events) use ($member, $taskId): Task {
            [$task, $board] = $this->access->task($member, $taskId);

            if (!$task->isCompleted()) {
                $this->lock($board);
                $this->close($task, $board, $member, $events);
                $this->repository->updateTask($task);
            }

            return $task;
        });
    }

    /**
     * Opens a done task again: no assignee has finished their share, and a task in a done column goes to the bottom
     * of the board's first open column. A task not done stays as it is.
     *
     * @throws LimitReached when that column is at its work-in-progress limit
     */
    public function reopen(string $member, string $taskId): Task
    {
        return $this->run(function (ArrayObject $events) use ($member, $taskId): Task {
            [$task, $board] = $this->access->task($member, $taskId);

            if (!$task->isCompleted()) {
                return $task;
            }

            $task->reopen();
            $from = $board->column($task->columnId());

            if ($from->done) {
                $this->lock($board);
                $to = $board->openColumn();
                $this->makeRoom($board, $to);
                $task->place($to->id, $this->bottom($board, $to, $task));
                $this->renumber($this->repository->column($board->id(), $from->id), $from->id, $task);
            }

            $this->repository->updateTask($task);
            $events[] = new TaskReopened($task->id(), $board->id(), $member);

            return $task;
        });
    }

    /**
     * Removes the task; the tasks below it in its column move up.
     */
    public function remove(string $member, string $taskId): void
    {
        $this->run(function (ArrayObject $events) use ($member, $taskId): void {
            [$task, $board] = $this->access->task($member, $taskId);
            $this->lock($board);
            $this->repository->removeTask($task);
            $this->renumber($this->repository->column($board->id(), $task->columnId()), $task->columnId(), $task);
            $events[] = new TaskRemoved($task->id(), $board->id(), $member);
        });
    }

    /**
     * Reads the task the member sees, changes it, and writes it, in one transaction.
     *
     * @param callable(Task, Board): mixed $change
     */
    private function change(string $member, string $taskId, callable $change): Task
    {
        return $this->repository->transactional(function () use ($member, $taskId, $change): Task {
            [$task, $board] = $this->access->task($member, $taskId);
            $change($task, $board);
            $this->repository->updateTask($task);

            return $task;
        });
    }

    /**
     * Runs the work in one transaction, then dispatches the events it gathered.
     *
     * @template T
     *
     * @param callable(ArrayObject<int, object>): T $work
     *
     * @return T
     */
    private function run(callable $work): mixed
    {
        $events = new ArrayObject();
        $result = $this->repository->transactional(static fn (): mixed => $work($events));

        foreach ($events as $event) {
            $this->events?->dispatch($event);
        }

        return $result;
    }

    /**
     * Writes the board first: two changes of its columns' tasks never interleave.
     */
    private function lock(Board $board): void
    {
        $this->repository->updateBoard($board);
    }

    /**
     * @throws LimitReached when an open column holds as many tasks as its limit
     */
    private function makeRoom(Board $board, Column $column): void
    {
        if (null !== $column->wipLimit && $this->repository->countColumn($board->id(), $column->id) >= $column->wipLimit) {
            throw LimitReached::wip($column->name, $column->wipLimit);
        }
    }

    /**
     * The place at the bottom of a column, the task being changed left out wherever it is stored.
     */
    private function bottom(Board $board, Column $column, Task $changed): int
    {
        return \count(array_filter($this->repository->column($board->id(), $column->id), static fn (Task $task): bool => $task->id() !== $changed->id()));
    }

    /**
     * Gives each task of a column its place in the list, from 0, writing those whose place changed; the task being
     * changed is placed, not written, and a list without it closes the gap it left.
     *
     * @param list<Task> $tasks
     */
    private function renumber(array $tasks, string $columnId, Task $changed): void
    {
        $tasks = array_values(array_filter($tasks, static fn (Task $task): bool => $task === $changed || $task->id() !== $changed->id()));
        $moved = [];

        foreach ($tasks as $position => $task) {
            if ($task === $changed) {
                $task->place($columnId, $position);
            } elseif ($task->position() !== $position) {
                $task->place($columnId, $position);
                $moved[] = $task;
            }
        }

        $this->repository->updatePlaces($moved);
    }

    /**
     * Completes the task, puts it at the bottom of the board's first done column when it sits in an open one, and
     * creates the next occurrence of a repeating task.
     *
     * @param ArrayObject<int, object> $events
     *
     * @throws LimitReached when the next occurrence finds the board full
     */
    private function close(Task $task, Board $board, string $member, ArrayObject $events): void
    {
        $now = $this->clock->now();
        $task->complete($now);
        $events[] = new TaskCompleted($task->id(), $board->id(), $member);
        $done = $board->doneColumn();
        $from = $board->column($task->columnId());

        if ($done instanceof Column && !$from->done) {
            $task->place($done->id, $this->bottom($board, $done, $task));
            $this->renumber($this->repository->column($board->id(), $from->id), $from->id, $task);
        }

        $dueAt = Repeats::next($task, $board, $now);

        if ($dueAt instanceof DateTimeImmutable) {
            if ($this->repository->countTasks($board->id()) >= $this->maxTasks) {
                throw LimitReached::tasks($this->maxTasks);
            }

            $open = $board->openColumn();
            $next = $task->next(new Ulid()->toBase32(), $open->id, $dueAt, $now);
            $next->place($open->id, $this->bottom($board, $open, $task));
            $this->repository->insertTask($next);
            $events[] = new TaskRecurred($task->id(), $next->id(), $board->id());
        }

        $task->repeat(null, null);
    }
}
