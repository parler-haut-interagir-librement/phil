<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Application;

use Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface;
use Phil\TasksBundle\Domain\Exception\ConcurrentChange;
use Phil\TasksBundle\Domain\Identifier;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\Link;
use Phil\TasksBundle\Domain\ValueObject\Target;
use Psr\Clock\ClockInterface;

/**
 * What the application tells the bundle and asks of it: a target removed or renamed, whose links stay and say so;
 * and a member's privacy rights — the export of what the bundle keeps of them, and its erasure. Each runs a page at a
 * time; a task changed meanwhile is read again and changed again, three times at most.
 */
final readonly class TaskMaintenance
{
    /** The tasks or boards read at a time. */
    public const int PAGE = 200;

    private const int ATTEMPTS = 3;

    public function __construct(
        private TaskRepositoryInterface $repository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Marks the links to the target removed, keeping the first date: the tasks keep them, and say so. Answers how many
     * tasks changed.
     */
    public function targetRemoved(Target $target): int
    {
        $at = $this->clock->now();

        return $this->eachLinked($target, static function (Task $task) use ($target, $at): bool {
            $link = $task->linkTo($target);

            if (!$link instanceof Link || $link->isRemoved()) {
                return false;
            }

            $task->link(new Link($target, $link->label, $at));

            return true;
        });
    }

    /**
     * Gives the links to the target its new title. Answers how many tasks changed.
     */
    public function targetRelabelled(Target $target, string $label): int
    {
        $label = Identifier::label($label);

        return $this->eachLinked($target, static function (Task $task) use ($target, $label): bool {
            $link = $task->linkTo($target);

            if (!$link instanceof Link || $link->label === $label) {
                return false;
            }

            $task->link(new Link($target, $label, $link->removedAt));

            return true;
        });
    }

    /**
     * What the bundle keeps of the member, for an access request: the boards they created, and the tasks they created
     * or are assigned to.
     *
     * @return array{boards: list<Board>, tasks: list<Task>}
     */
    public function export(string $member): array
    {
        $member = Identifier::member($member);
        $boards = [];
        $tasks = [];

        for ($after = null; [] !== $page = $this->repository->boardsCreatedBy($member, $after, self::PAGE); $after = end($page)->id()) {
            array_push($boards, ...$page);
        }

        for ($after = null; [] !== $page = $this->repository->involving($member, $after, self::PAGE); $after = end($page)->id()) {
            array_push($tasks, ...$page);
        }

        return ['boards' => $boards, 'tasks' => $tasks];
    }

    /**
     * Erases the member: taken off every task, and no longer the creator of a board or a task. The tasks stay with
     * their team. Answers how many boards and tasks changed.
     */
    public function forget(string $member): int
    {
        $member = Identifier::member($member);
        $changed = 0;

        while ([] !== $page = $this->repository->boardsCreatedBy($member, null, self::PAGE)) {
            foreach ($page as $board) {
                if ($this->retry(fn (): ?Board => $this->repository->board($board->id()), static fn (Board $board): bool => $board->forgetCreator())) {
                    ++$changed;
                }
            }
        }

        while ([] !== $page = $this->repository->involving($member, null, self::PAGE)) {
            foreach ($page as $task) {
                if ($this->retry(fn (): ?Task => $this->repository->task($task->id()), static fn (Task $task): bool => $task->forget($member))) {
                    ++$changed;
                }
            }
        }

        return $changed;
    }

    /**
     * @param callable(Task): bool $change
     */
    private function eachLinked(Target $target, callable $change): int
    {
        $changed = 0;

        for ($after = null; [] !== $page = $this->repository->linkedTo($target, $after, self::PAGE); $after = end($page)->id()) {
            foreach ($page as $task) {
                if ($this->retry(fn (): ?Task => $this->repository->task($task->id()), $change)) {
                    ++$changed;
                }
            }
        }

        return $changed;
    }

    /**
     * Reads the board or the task, changes it, and writes it when the change says so; read again and changed again
     * when another write went first.
     *
     * @template T of Board|Task
     *
     * @param callable(): ?T    $read
     * @param callable(T): bool $change
     */
    private function retry(callable $read, callable $change): bool
    {
        for ($attempt = 1;; ++$attempt) {
            $object = $read();

            if (null === $object || !$change($object)) {
                return false;
            }

            try {
                $object instanceof Board ? $this->repository->updateBoard($object) : $this->repository->updateTask($object);

                return true;
            } catch (ConcurrentChange $concurrent) {
                if ($attempt >= self::ATTEMPTS) {
                    throw $concurrent;
                }
            }
        }
    }
}
