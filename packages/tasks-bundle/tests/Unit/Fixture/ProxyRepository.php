<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface;
use Phil\TasksBundle\Domain\Exception\ConcurrentChange;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\Target;

/**
 * A repository of the tests over another: its next writes of a board or a task lose to another write, so many times,
 * and its tasks vanish between the listing and the reading when asked.
 */
final class ProxyRepository implements TaskRepositoryInterface
{
    public int $losses = 0;

    public bool $vanish = false;

    public function __construct(private readonly TaskRepositoryInterface $inner)
    {
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        return $this->inner->transactional($work);
    }

    #[Override]
    public function board(string $id): ?Board
    {
        return $this->inner->board($id);
    }

    #[Override]
    public function insertBoard(Board $board): void
    {
        $this->inner->insertBoard($board);
    }

    #[Override]
    public function updateBoard(Board $board): void
    {
        if ($this->losses > 0) {
            --$this->losses;

            throw ConcurrentChange::of('board', $board->id());
        }

        $this->inner->updateBoard($board);
    }

    #[Override]
    public function boards(string $team, bool $archived): array
    {
        return $this->inner->boards($team, $archived);
    }

    #[Override]
    public function countBoards(string $team): int
    {
        return $this->inner->countBoards($team);
    }

    #[Override]
    public function task(string $id): ?Task
    {
        return $this->vanish ? null : $this->inner->task($id);
    }

    #[Override]
    public function insertTask(Task $task): void
    {
        $this->inner->insertTask($task);
    }

    #[Override]
    public function updateTask(Task $task): void
    {
        if ($this->losses > 0) {
            --$this->losses;

            throw ConcurrentChange::of('task', $task->id());
        }

        $this->inner->updateTask($task);
    }

    #[Override]
    public function updatePlaces(array $tasks): void
    {
        $this->inner->updatePlaces($tasks);
    }

    #[Override]
    public function removeTask(Task $task): void
    {
        $this->inner->removeTask($task);
    }

    #[Override]
    public function tasks(string $boardId): array
    {
        return $this->inner->tasks($boardId);
    }

    #[Override]
    public function column(string $boardId, string $columnId): array
    {
        return $this->inner->column($boardId, $columnId);
    }

    #[Override]
    public function countTasks(string $boardId): int
    {
        return $this->inner->countTasks($boardId);
    }

    #[Override]
    public function countColumn(string $boardId, string $columnId): int
    {
        return $this->inner->countColumn($boardId, $columnId);
    }

    #[Override]
    public function dueBetween(string $boardId, DateTimeImmutable $from, DateTimeImmutable $to, int $limit): array
    {
        return $this->inner->dueBetween($boardId, $from, $to, $limit);
    }

    #[Override]
    public function assignedTo(string $member, bool $completed, int $limit, int $offset): array
    {
        return $this->inner->assignedTo($member, $completed, $limit, $offset);
    }

    #[Override]
    public function linkedTo(Target $target, ?string $after, int $limit): array
    {
        return $this->inner->linkedTo($target, $after, $limit);
    }

    #[Override]
    public function involving(string $member, ?string $after, int $limit): array
    {
        return $this->inner->involving($member, $after, $limit);
    }

    #[Override]
    public function boardsCreatedBy(string $member, ?string $after, int $limit): array
    {
        return $this->inner->boardsCreatedBy($member, $after, $limit);
    }
}
