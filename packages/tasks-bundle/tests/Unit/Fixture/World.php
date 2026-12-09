<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Fixture;

use Phil\TasksBundle\Application\Boards;
use Phil\TasksBundle\Application\TaskDetails;
use Phil\TasksBundle\Application\TaskMaintenance;
use Phil\TasksBundle\Application\Tasks;
use Phil\TasksBundle\Application\TaskViews;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Infrastructure\Memory\InMemoryTaskRepository;
use Symfony\Component\Clock\MockClock;

/**
 * The services of the bundle over a memory store, a clock that stands still, a policy of two teams and a recording
 * dispatcher. Ana manages the crew, where Bob, Cat and 42 work; Dan manages and works in another team.
 */
final class World
{
    public InMemoryTaskRepository $repository;

    public MockClock $clock;

    public RecordingDispatcher $events;

    public TeamRules $policy;

    public Boards $boards;

    public Tasks $tasks;

    public TaskDetails $details;

    public TaskViews $views;

    public TaskMaintenance $maintenance;

    /**
     * @param list<string> $targetTypes
     */
    public function __construct(int $maxBoards = Boards::DEFAULT_MAX_BOARDS, int $maxTasks = Tasks::DEFAULT_MAX_TASKS, array $targetTypes = [])
    {
        $this->repository = new InMemoryTaskRepository();
        $this->clock = new MockClock('2026-12-07 09:00:00 UTC');
        $this->events = new RecordingDispatcher();
        $this->policy = new TeamRules();
        $this->boards = new Boards($this->repository, $this->policy, $this->clock, $this->events, $maxBoards);
        $this->tasks = new Tasks($this->repository, $this->policy, $this->clock, $this->events, $maxTasks);
        $this->details = new TaskDetails($this->repository, $this->policy, $this->clock, $targetTypes);
        $this->views = new TaskViews($this->repository, $this->policy);
        $this->maintenance = new TaskMaintenance($this->repository, $this->clock);
    }

    /**
     * A board of the crew, To do, In progress (at most 2) and Done, created by Ana; its events forgotten.
     */
    public function board(string $name = 'Convention', string $timezone = 'UTC'): Board
    {
        $board = $this->boards->create('ana', 'crew', $name, $timezone, [
            ['name' => 'To do'],
            ['name' => 'In progress', 'wip' => 2],
            ['name' => 'Done', 'done' => true],
        ]);
        $this->events->take();

        return $board;
    }

    /**
     * A task created by Bob in a column of the board, the first open one when null; its events forgotten.
     */
    public function task(Board $board, string $title = 'Book the hall', ?string $columnId = null): Task
    {
        $task = $this->tasks->create('bob', $board->id(), $title, $columnId);
        $this->events->take();

        return $task;
    }

    /**
     * The identifier of the board's column at a place, from 0.
     */
    public static function column(Board $board, int $place): string
    {
        return $board->columns()[$place]->id;
    }

    /**
     * The titles of the tasks of a column, from the top, as stored.
     *
     * @return list<string>
     */
    public function titles(Board $board, int $place): array
    {
        return array_map(static fn (Task $task): string => $task->title().'@'.$task->position(), $this->repository->column($board->id(), self::column($board, $place)));
    }
}
