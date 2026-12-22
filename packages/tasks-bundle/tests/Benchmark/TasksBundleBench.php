<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Benchmark;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Phil\Bench\Attribute\Groups;
use Phil\TasksBundle\Application\Boards;
use Phil\TasksBundle\Application\Tasks;
use Phil\TasksBundle\Application\TaskViews;
use Phil\TasksBundle\Domain\ValueObject\Column;
use Phil\TasksBundle\Infrastructure\Doctrine\DbalTaskRepository;
use Phil\TasksBundle\Infrastructure\Doctrine\TaskTables;
use Phil\TasksBundle\Infrastructure\Policy\OpenTeamPolicy;
use Symfony\Component\Clock\MockClock;

/**
 * What a team's pages read and write most, over the DBAL store on SQLite in memory: a board of 500 tasks in four
 * columns read whole, the open tasks of a member assigned to 50 of them, and a task moved to the top of another
 * column, which renumbers both columns.
 */
#[Groups('tasks-bundle')]
final class TasksBundleBench
{
    private readonly Tasks $tasks;

    private readonly TaskViews $views;

    private readonly string $boardId;

    /** @var list<string> */
    private array $columns;

    private readonly string $moved;

    private int $turn = 0;

    public function __construct()
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (TaskTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $repository = new DbalTaskRepository($connection);
        $policy = new OpenTeamPolicy();
        $clock = new MockClock('2026-12-07 09:00:00 UTC');
        $board = new Boards($repository, $policy, $clock)->create('lead', 'crew', 'Convention', 'UTC', [['name' => 'Backlog'], ['name' => 'To do'], ['name' => 'Doing'], ['name' => 'Done', 'done' => true]]);
        $this->tasks = new Tasks($repository, $policy, $clock);
        $this->views = new TaskViews($repository, $policy);
        $this->boardId = $board->id();
        $this->columns = array_map(static fn (Column $column): string => $column->id, $board->columns());

        $moved = '';

        for ($i = 0; $i < 500; ++$i) {
            $task = $this->tasks->create('lead', $this->boardId, 'Task '.$i, $this->columns[$i % 3]);
            $moved = $task->id();

            if (0 === $i % 10) {
                $this->tasks->assign('lead', $task->id(), 'member-1');
            }
        }

        $this->moved = $moved;
    }

    public function benchTheBoardReadWhole(): void
    {
        $this->views->board('lead', $this->boardId);
    }

    public function benchTheOpenTasksOfAMember(): void
    {
        $this->views->assignedTo('member-1');
    }

    public function benchATaskMovedToTheTopOfAnotherColumn(): void
    {
        $this->tasks->move('lead', $this->moved, $this->columns[$this->turn++ % 2], 0);
    }
}
