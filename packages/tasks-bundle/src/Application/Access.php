<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Application;

use Phil\TasksBundle\Application\Contract\TeamPolicyInterface;
use Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface;
use Phil\TasksBundle\Domain\Exception\BoardNotFound;
use Phil\TasksBundle\Domain\Exception\NotAllowed;
use Phil\TasksBundle\Domain\Exception\TaskNotFound;
use Phil\TasksBundle\Domain\Identifier;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;

/**
 * Reads a board or a task for a member, through the policy: a board of a team the member does not belong to answers
 * as an unknown one, and so does its tasks.
 *
 * @internal
 */
final readonly class Access
{
    public function __construct(
        private TaskRepositoryInterface $repository,
        private TeamPolicyInterface $policy,
    ) {
    }

    /**
     * @throws BoardNotFound when there is no such board, or the member does not see it
     */
    public function board(string $member, string $boardId): Board
    {
        $board = $this->repository->board(Identifier::id($boardId, 'board'));

        if (!$board instanceof Board || !$this->policy->canSee(Identifier::member($member), $board->team())) {
            throw BoardNotFound::of($boardId);
        }

        return $board;
    }

    /**
     * @throws NotAllowed when the member does not manage the board's team
     */
    public function managed(string $member, string $boardId): Board
    {
        $board = $this->board($member, $boardId);
        $this->manage($member, $board->team());

        return $board;
    }

    /**
     * @return array{Task, Board}
     *
     * @throws TaskNotFound when there is no such task, or the member does not see its board
     */
    public function task(string $member, string $taskId): array
    {
        $task = $this->repository->task(Identifier::id($taskId, 'task'));
        $board = $task instanceof Task ? $this->repository->board($task->boardId()) : null;

        if (!$task instanceof Task || !$board instanceof Board || !$this->policy->canSee(Identifier::member($member), $board->team())) {
            throw TaskNotFound::of($taskId);
        }

        return [$task, $board];
    }

    public function sees(string $member, string $team): bool
    {
        return $this->policy->canSee(Identifier::member($member), Identifier::team($team));
    }

    /**
     * @throws NotAllowed when the member does not belong to the team
     */
    public function see(string $member, string $team): void
    {
        if (!$this->sees($member, $team)) {
            throw NotAllowed::because('The member does not belong to the team.');
        }
    }

    /**
     * @throws NotAllowed when the member does not manage the team
     */
    public function manage(string $member, string $team): void
    {
        if (!$this->policy->canManage(Identifier::member($member), Identifier::team($team))) {
            throw NotAllowed::because('The member does not manage the team.');
        }
    }
}
