<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface;
use Phil\TasksBundle\Domain\Exception\ConcurrentChange;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\Link;
use Phil\TasksBundle\Domain\ValueObject\Target;
use Throwable;

/**
 * The boards and their tasks in memory, for tests and demonstrations: each object is kept and answered as a copy, so
 * that a write is seen only once saved, as with a database.
 */
final class InMemoryTaskRepository implements TaskRepositoryInterface
{
    /** @var array<string, Board> */
    private array $boards = [];

    /** @var array<string, Task> */
    private array $tasks = [];

    /** Forgets every board and task: between two requests of a worker, or two tests. */
    public function reset(): void
    {
        $this->boards = [];
        $this->tasks = [];
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        $boards = $this->boards;
        $tasks = $this->tasks;

        try {
            return $work();
        } catch (Throwable $throwable) {
            $this->boards = $boards;
            $this->tasks = $tasks;

            throw $throwable;
        }
    }

    #[Override]
    public function board(string $id): ?Board
    {
        return isset($this->boards[$id]) ? clone $this->boards[$id] : null;
    }

    #[Override]
    public function insertBoard(Board $board): void
    {
        $this->boards[$board->id()] = clone $board;
    }

    #[Override]
    public function updateBoard(Board $board): void
    {
        if (($this->boards[$board->id()] ?? null)?->revision() !== $board->revision()) {
            throw ConcurrentChange::of('board', $board->id());
        }

        $board->revisionSaved();
        $this->boards[$board->id()] = clone $board;
    }

    #[Override]
    public function boards(string $team, bool $archived): array
    {
        $boards = array_filter($this->boards, static fn (Board $board): bool => $board->team() === $team && $board->isArchived() === $archived);
        $order = static fn (Board $board): array => [mb_strtolower($board->name()), $board->id()];
        usort($boards, static fn (Board $one, Board $other): int => $order($one) <=> $order($other));

        return array_map(static fn (Board $board): Board => clone $board, $boards);
    }

    #[Override]
    public function countBoards(string $team): int
    {
        return \count(array_filter($this->boards, static fn (Board $board): bool => $board->team() === $team));
    }

    #[Override]
    public function task(string $id): ?Task
    {
        return isset($this->tasks[$id]) ? clone $this->tasks[$id] : null;
    }

    #[Override]
    public function insertTask(Task $task): void
    {
        $this->tasks[$task->id()] = clone $task;
    }

    #[Override]
    public function updateTask(Task $task): void
    {
        if (($this->tasks[$task->id()] ?? null)?->revision() !== $task->revision()) {
            throw ConcurrentChange::of('task', $task->id());
        }

        $task->revisionSaved();
        $this->tasks[$task->id()] = clone $task;
    }

    #[Override]
    public function updatePlaces(array $tasks): void
    {
        foreach ($tasks as $task) {
            $kept = $this->tasks[$task->id()] ?? null;

            if ($kept?->revision() !== $task->revision()) {
                throw ConcurrentChange::of('task', $task->id());
            }

            $kept = clone $kept;
            $kept->place($task->columnId(), $task->position());
            $kept->revisionSaved();
            $task->revisionSaved();
            $this->tasks[$task->id()] = $kept;
        }
    }

    #[Override]
    public function removeTask(Task $task): void
    {
        unset($this->tasks[$task->id()]);
    }

    #[Override]
    public function tasks(string $boardId): array
    {
        return $this->sorted(
            static fn (Task $task): bool => $task->boardId() === $boardId,
            static fn (Task $task): array => [$task->columnId(), $task->position(), $task->id()],
        );
    }

    #[Override]
    public function column(string $boardId, string $columnId): array
    {
        return $this->sorted(
            static fn (Task $task): bool => $task->boardId() === $boardId && $task->columnId() === $columnId,
            static fn (Task $task): array => [$task->position(), $task->id()],
        );
    }

    #[Override]
    public function countTasks(string $boardId): int
    {
        return \count(array_filter($this->tasks, static fn (Task $task): bool => $task->boardId() === $boardId));
    }

    #[Override]
    public function countColumn(string $boardId, string $columnId): int
    {
        return \count($this->column($boardId, $columnId));
    }

    #[Override]
    public function dueBetween(string $boardId, DateTimeImmutable $from, DateTimeImmutable $to, int $limit): array
    {
        return \array_slice($this->sorted(
            static fn (Task $task): bool => $task->boardId() === $boardId && $task->dueAt() >= $from && $task->dueAt() < $to,
            static fn (Task $task): array => [$task->dueAt(), $task->id()],
        ), 0, $limit);
    }

    #[Override]
    public function assignedTo(string $member, bool $completed, int $limit, int $offset): array
    {
        return \array_slice($this->sorted(
            static fn (Task $task): bool => $task->isAssigned($member) && $task->isCompleted() === $completed,
            static fn (Task $task): array => [!$task->dueAt() instanceof DateTimeImmutable, $task->dueAt(), $task->id()],
        ), $offset, $limit);
    }

    #[Override]
    public function linkedTo(Target $target, ?string $after, int $limit): array
    {
        $after ??= '';

        return \array_slice($this->sorted(
            static fn (Task $task): bool => $task->linkTo($target) instanceof Link && $task->id() > $after,
            static fn (Task $task): array => [$task->id()],
        ), 0, $limit);
    }

    #[Override]
    public function involving(string $member, ?string $after, int $limit): array
    {
        $after ??= '';

        return \array_slice($this->sorted(
            static fn (Task $task): bool => ($task->isAssigned($member) || $task->createdBy() === $member) && $task->id() > $after,
            static fn (Task $task): array => [$task->id()],
        ), 0, $limit);
    }

    #[Override]
    public function boardsCreatedBy(string $member, ?string $after, int $limit): array
    {
        $after ??= '';

        $boards = array_filter($this->boards, static fn (Board $board): bool => $board->createdBy() === $member && $board->id() > $after);
        ksort($boards, \SORT_STRING);

        return array_map(static fn (Board $board): Board => clone $board, \array_slice(array_values($boards), 0, $limit));
    }

    /**
     * Copies of the tasks kept, sorted by their key.
     *
     * @param callable(Task): bool                    $keep
     * @param callable(Task): array<array-key, mixed> $key
     *
     * @return list<Task>
     */
    private function sorted(callable $keep, callable $key): array
    {
        $tasks = array_filter($this->tasks, $keep);
        usort($tasks, static fn (Task $one, Task $other): int => $key($one) <=> $key($other));

        return array_map(static fn (Task $task): Task => clone $task, $tasks);
    }
}
