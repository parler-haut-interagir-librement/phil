<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Application;

use Phil\TasksBundle\Application\Contract\TeamPolicyInterface;
use Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface;
use Phil\TasksBundle\Domain\Event\BoardCreated;
use Phil\TasksBundle\Domain\Exception\BoardNotFound;
use Phil\TasksBundle\Domain\Exception\ColumnNotFound;
use Phil\TasksBundle\Domain\Exception\ConcurrentChange;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Exception\LimitReached;
use Phil\TasksBundle\Domain\Exception\NotAllowed;
use Phil\TasksBundle\Domain\Identifier;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\ValueObject\Column;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * A team's kanban boards: created and changed by those who manage the team, seen by those who belong to it. A board
 * has its columns in order, each with its work-in-progress limit, some of them done; a column is taken away only once
 * empty. Every change of a board is conditional on the revision it was read at, and throws ConcurrentChange when
 * another change went first.
 */
final readonly class Boards
{
    public const int DEFAULT_MAX_BOARDS = 100;

    public const int MAX_BOARDS = 1_000;

    /** The columns of a board created without any: work to do, work in progress, work done. */
    public const array DEFAULT_COLUMNS = [
        ['name' => 'To do'],
        ['name' => 'In progress'],
        ['name' => 'Done', 'done' => true],
    ];

    private Access $access;

    public function __construct(
        private TaskRepositoryInterface $repository,
        TeamPolicyInterface $policy,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private int $maxBoards = self::DEFAULT_MAX_BOARDS,
    ) {
        if ($maxBoards < 1 || $maxBoards > self::MAX_BOARDS) {
            throw InvalidTask::because(\sprintf('A team keeps 1 to %d boards at most.', self::MAX_BOARDS));
        }

        $this->access = new Access($repository, $policy);
    }

    /**
     * Creates a board for the team, with the columns given in order, or the default ones.
     *
     * @param list<array{name: string, wip?: ?int, done?: bool}>|null $columns
     *
     * @throws NotAllowed   when the member does not manage the team
     * @throws LimitReached when the team keeps as many boards as allowed
     */
    public function create(string $member, string $team, string $name, string $timezone = 'UTC', ?array $columns = null): Board
    {
        $member = Identifier::member($member);
        $team = Identifier::team($team);
        $this->access->manage($member, $team);

        $board = new Board(
            new Ulid()->toBase32(),
            $team,
            $name,
            $timezone,
            array_map(static fn (array $column): Column => new Column(new Ulid()->toBase32(), $column['name'], $column['wip'] ?? null, $column['done'] ?? false), $columns ?? self::DEFAULT_COLUMNS),
            $member,
            $this->clock->now(),
        );

        $this->repository->transactional(function () use ($board, $team): void {
            if ($this->repository->countBoards($team) >= $this->maxBoards) {
                throw LimitReached::boards($this->maxBoards);
            }

            $this->repository->insertBoard($board);
        });

        $this->events?->dispatch(new BoardCreated($board->id(), $team, $member));

        return $board;
    }

    /**
     * @throws BoardNotFound when there is no such board, or the member does not see it
     */
    public function get(string $member, string $boardId): Board
    {
        return $this->access->board($member, $boardId);
    }

    /**
     * The team's boards, by name; the archived ones when asked.
     *
     * @return list<Board>
     *
     * @throws NotAllowed when the member does not belong to the team
     */
    public function boards(string $member, string $team, bool $archived = false): array
    {
        $this->access->see($member, $team);

        return $this->repository->boards(Identifier::team($team), $archived);
    }

    /**
     * @throws ConcurrentChange when the board changed since it was read
     */
    public function rename(string $member, string $boardId, string $name): Board
    {
        return $this->change($member, $boardId, static fn (Board $board) => $board->rename($name));
    }

    /**
     * Adds a column at a place among the others, from 0, or last when null. A done column has no work-in-progress
     * limit; whether a column is done is set here, once.
     */
    public function addColumn(string $member, string $boardId, string $name, ?int $position = null, ?int $wipLimit = null, bool $done = false): Column
    {
        $column = new Column(new Ulid()->toBase32(), $name, $wipLimit, $done);
        $this->change($member, $boardId, static fn (Board $board) => $board->addColumn($column, $position));

        return $column;
    }

    /**
     * @throws ColumnNotFound when the board has no such column
     */
    public function renameColumn(string $member, string $boardId, string $columnId, string $name): Board
    {
        return $this->change($member, $boardId, static fn (Board $board) => $board->replaceColumn($board->column($columnId)->renamed($name)));
    }

    /**
     * Sets the work-in-progress limit of a column, or takes it away when null. A limit below the tasks the column
     * already holds is kept: no task enters it until enough have left.
     */
    public function limitColumn(string $member, string $boardId, string $columnId, ?int $wipLimit): Board
    {
        return $this->change($member, $boardId, static fn (Board $board) => $board->replaceColumn($board->column($columnId)->limited($wipLimit)));
    }

    /**
     * Moves a column to a place among the others, from 0, or last when past the end.
     */
    public function moveColumn(string $member, string $boardId, string $columnId, int $position): Board
    {
        return $this->change($member, $boardId, static fn (Board $board) => $board->moveColumn($columnId, $position));
    }

    /**
     * Takes an empty column away.
     *
     * @throws InvalidTask when a task still sits in it
     */
    public function removeColumn(string $member, string $boardId, string $columnId): Board
    {
        return $this->change($member, $boardId, function (Board $board) use ($columnId): void {
            if ($this->repository->countColumn($board->id(), $columnId) > 0) {
                throw InvalidTask::because('A column is taken away once empty: move its tasks first.');
            }

            $board->removeColumn($columnId);
        });
    }

    /**
     * Archives the board: it keeps its tasks, takes no new one, and leaves the list of the team's boards.
     */
    public function archive(string $member, string $boardId): Board
    {
        return $this->change($member, $boardId, fn (Board $board) => $board->archive($this->clock->now()));
    }

    public function unarchive(string $member, string $boardId): Board
    {
        return $this->change($member, $boardId, static fn (Board $board) => $board->unarchive());
    }

    /**
     * Reads the board the member manages, changes it, and writes it, in one transaction.
     *
     * @param callable(Board): mixed $change
     */
    private function change(string $member, string $boardId, callable $change): Board
    {
        return $this->repository->transactional(function () use ($member, $boardId, $change): Board {
            $board = $this->access->managed($member, $boardId);
            $change($board);
            $this->repository->updateBoard($board);

            return $board;
        });
    }
}
