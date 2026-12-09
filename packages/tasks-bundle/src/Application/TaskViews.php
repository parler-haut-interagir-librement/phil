<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Application;

use DateTimeImmutable;
use Phil\TasksBundle\Application\Contract\TeamPolicyInterface;
use Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface;
use Phil\TasksBundle\Domain\Exception\BoardNotFound;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Identifier;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\Target;

/**
 * The views of the same tasks: the board and its columns, the calendar of their due dates, the list of a member's own
 * tasks across boards, and the tasks linked to a target of the application. Each shows only the boards of the teams
 * the member belongs to, and every listing is bounded.
 */
final readonly class TaskViews
{
    private Access $access;

    public function __construct(
        private TaskRepositoryInterface $repository,
        private TeamPolicyInterface $policy,
    ) {
        $this->access = new Access($repository, $policy);
    }

    /**
     * The board, its columns in order, each with its tasks from the top.
     *
     * @throws BoardNotFound when there is no such board, or the member does not see it
     */
    public function board(string $member, string $boardId): BoardView
    {
        $board = $this->access->board($member, $boardId);
        $tasks = [];

        foreach ($this->repository->tasks($board->id()) as $task) {
            $tasks[$task->columnId()][] = $task;
        }

        return new BoardView($board, $tasks);
    }

    /**
     * The tasks of the board due from a moment, included, to another, excluded — a month of a calendar —, the
     * earliest first.
     *
     * @return list<Task>
     */
    public function calendar(string $member, string $boardId, DateTimeImmutable $from, DateTimeImmutable $to, int $limit = Identifier::MAX_PAGE): array
    {
        $board = $this->access->board($member, $boardId);
        Identifier::limit($limit);

        if ($to <= $from) {
            throw InvalidTask::because('A calendar ends after it starts.');
        }

        return $this->repository->dueBetween($board->id(), Identifier::instant($from), Identifier::instant($to), $limit);
    }

    /**
     * The tasks the member is assigned to, open ones or done ones, those due first, on the boards of the teams they
     * still belong to.
     *
     * @return list<Task>
     */
    public function assignedTo(string $member, bool $completed = false, int $limit = 50, int $offset = 0): array
    {
        $member = Identifier::member($member);
        Identifier::page($limit, $offset);

        return $this->visible($member, $this->repository->assignedTo($member, $completed, $limit, $offset));
    }

    /**
     * The tasks linked to a target — the room of a session, a supplier, a piece of equipment —, by identifier, after
     * the one given, among those the member sees: a page may hold fewer tasks than asked; the next starts after the
     * last identifier read.
     *
     * @return list<Task>
     */
    public function linkedTo(string $member, Target $target, ?string $after = null, int $limit = 50): array
    {
        $member = Identifier::member($member);
        Identifier::limit($limit);

        return $this->visible($member, $this->repository->linkedTo($target, null === $after ? null : Identifier::id($after, 'task'), $limit));
    }

    /**
     * @param list<Task> $tasks
     *
     * @return list<Task>
     */
    private function visible(string $member, array $tasks): array
    {
        $seen = [];

        return array_values(array_filter($tasks, function (Task $task) use ($member, &$seen): bool {
            return $seen[$task->boardId()] ??= $this->sees($member, $task->boardId());
        }));
    }

    private function sees(string $member, string $boardId): bool
    {
        $board = $this->repository->board($boardId);

        return $board instanceof Board && $this->policy->canSee($member, $board->team());
    }
}
