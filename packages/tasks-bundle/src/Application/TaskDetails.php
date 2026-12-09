<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Application;

use Phil\TasksBundle\Application\Contract\TeamPolicyInterface;
use Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface;
use Phil\TasksBundle\Domain\Exception\ConcurrentChange;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Identifier;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\Link;
use Phil\TasksBundle\Domain\ValueObject\Target;
use Psr\Clock\ClockInterface;

/**
 * What a task carries besides its place on the board: its links to the targets of the application — a session, a
 * room, a piece of equipment, a supplier —, each with the title the target had, and its checklist of sub-tasks. Each
 * change is conditional on the revision the task was read at, and throws ConcurrentChange when another went first.
 */
final readonly class TaskDetails
{
    /** @var array<string, string> */
    private array $targetTypes;

    private Access $access;

    /**
     * @param list<string> $targetTypes the target types tasks link to; every type when empty
     */
    public function __construct(
        private TaskRepositoryInterface $repository,
        TeamPolicyInterface $policy,
        private ClockInterface $clock,
        array $targetTypes = [],
    ) {
        $types = [];

        foreach ($targetTypes as $type) {
            $types[$type] = Identifier::type($type);
        }

        $this->targetTypes = $types;
        $this->access = new Access($repository, $policy);
    }

    /**
     * Links the task to a target, with its title as the label; a target already linked takes the new label.
     *
     * @throws InvalidTask when the type is not linked to, or the task has as many links as allowed
     */
    public function link(string $member, string $taskId, Target $target, string $label): Task
    {
        if ([] !== $this->targetTypes && !isset($this->targetTypes[$target->type])) {
            throw InvalidTask::because(\sprintf('Tasks are not linked to targets of the type "%s".', $target->type));
        }

        $link = new Link($target, $label);

        return $this->change($member, $taskId, static fn (Task $task) => $task->link($link));
    }

    public function unlink(string $member, string $taskId, Target $target): Task
    {
        return $this->change($member, $taskId, static fn (Task $task): bool => $task->unlink($target));
    }

    /**
     * Adds an item at the end of the task's checklist.
     */
    public function addItem(string $member, string $taskId, string $label): Task
    {
        return $this->change($member, $taskId, static fn (Task $task) => $task->addItem($label));
    }

    /**
     * Checks an item of the checklist, by its place from 0.
     */
    public function checkItem(string $member, string $taskId, int $index): Task
    {
        return $this->change($member, $taskId, fn (Task $task) => $task->checkItem($index, $this->clock->now()));
    }

    public function uncheckItem(string $member, string $taskId, int $index): Task
    {
        return $this->change($member, $taskId, static fn (Task $task) => $task->checkItem($index, null));
    }

    public function removeItem(string $member, string $taskId, int $index): Task
    {
        return $this->change($member, $taskId, static fn (Task $task) => $task->removeItem($index));
    }

    /**
     * @param callable(Task): mixed $change
     *
     * @throws ConcurrentChange when the task changed since it was read
     */
    private function change(string $member, string $taskId, callable $change): Task
    {
        return $this->repository->transactional(function () use ($member, $taskId, $change): Task {
            $task = $this->access->task($member, $taskId)[0];
            $change($task);
            $this->repository->updateTask($task);

            return $task;
        });
    }
}
