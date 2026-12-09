<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\TasksBundle\Application\Access;
use Phil\TasksBundle\Application\Repeats;
use Phil\TasksBundle\Application\Tasks;
use Phil\TasksBundle\Domain\Event\AssigneeFinished;
use Phil\TasksBundle\Domain\Event\TaskAssigned;
use Phil\TasksBundle\Domain\Event\TaskCompleted;
use Phil\TasksBundle\Domain\Event\TaskCreated;
use Phil\TasksBundle\Domain\Event\TaskMoved;
use Phil\TasksBundle\Domain\Event\TaskRecurred;
use Phil\TasksBundle\Domain\Event\TaskRemoved;
use Phil\TasksBundle\Domain\Event\TaskReopened;
use Phil\TasksBundle\Domain\Event\TaskUnassigned;
use Phil\TasksBundle\Domain\Exception\BoardNotFound;
use Phil\TasksBundle\Domain\Exception\ColumnNotFound;
use Phil\TasksBundle\Domain\Exception\ConcurrentChange;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Exception\LimitReached;
use Phil\TasksBundle\Domain\Exception\NotAllowed;
use Phil\TasksBundle\Domain\Exception\TaskNotFound;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\Column;
use Phil\TasksBundle\Infrastructure\Memory\InMemoryTaskRepository;
use Phil\TasksBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\TasksBundle\Tests\Unit\Fixture\TeamRules;
use Phil\TasksBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Tasks::class)]
#[CoversClass(Access::class)]
#[CoversClass(Repeats::class)]
#[CoversClass(TaskNotFound::class)]
#[CoversClass(LimitReached::class)]
final class TasksTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    private Board $board;

    private string $todo;

    private string $doing;

    private string $done;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->board = $this->world->board();
        [$this->todo, $this->doing, $this->done] = array_map(static fn (Column $column): string => $column->id, $this->board->columns());
    }

    private function stored(string $id): Task
    {
        $task = $this->world->repository->task($id);
        self::assertNotNull($task);

        return $task;
    }

    public function testCreatingATask(): void
    {
        $task = $this->world->tasks->create('bob', $this->board->id(), ' Book the hall ', description: 'Two rooms', dueAt: new DateTimeImmutable('2026-12-20 12:00:00-05:00'));

        self::assertSame('Book the hall', $task->title());
        self::assertSame('Two rooms', $task->description());
        self::assertSame('2026-12-20T17:00:00+00:00', $task->dueAt()?->format(\DATE_ATOM));
        self::assertSame($this->todo, $task->columnId());
        self::assertSame(0, $task->position());
        self::assertSame('bob', $task->createdBy());
        self::assertSame('2026-12-07T09:00:00+00:00', $task->createdAt()->format(\DATE_ATOM));
        self::assertFalse($task->isCompleted());
        self::assertEquals($task, $this->stored($task->id()));
        self::assertEquals([new TaskCreated($task->id(), $this->board->id(), 'bob')], $this->world->events->take());

        $second = $this->world->tasks->create('cat', $this->board->id(), 'Print badges', $this->todo);
        self::assertSame(1, $second->position());
        self::assertSame(['Book the hall@0', 'Print badges@1'], $this->world->titles($this->board, 0));
        self::assertSame(2, $this->world->repository->board($this->board->id())?->revision());
    }

    public function testATaskCreatedInADoneColumnIsDone(): void
    {
        $task = $this->world->tasks->create('bob', $this->board->id(), 'Already done', $this->done);

        self::assertTrue($task->isCompleted());
        self::assertSame('2026-12-07T09:00:00+00:00', $task->completedAt()?->format(\DATE_ATOM));
        self::assertSame($this->done, $task->columnId());
    }

    public function testATaskIsCreatedOnABoardTheMemberSees(): void
    {
        self::assertThrown(BoardNotFound::class, null, fn (): Task => $this->world->tasks->create('dan', $this->board->id(), 'Nope'));
        self::assertThrown(ColumnNotFound::class, null, fn (): Task => $this->world->tasks->create('bob', $this->board->id(), 'Nope', '01JKC0000000000000000000ZZ'));
        self::assertThrown(InvalidTask::class, 'title', fn (): Task => $this->world->tasks->create('bob', $this->board->id(), ''));
        self::assertThrown(InvalidTask::class, 'A member is', fn (): Task => $this->world->tasks->create('bob@example.org', $this->board->id(), 'T'));

        $this->world->boards->archive('ana', $this->board->id());
        self::assertThrown(InvalidTask::class, 'An archived board takes no new task.', fn (): Task => $this->world->tasks->create('bob', $this->board->id(), 'Late'));
        self::assertSame(0, $this->world->repository->countTasks($this->board->id()));
        self::assertSame([], $this->world->events->take());
    }

    public function testTheBoundsOfTheTasks(): void
    {
        $world = new World(maxTasks: 2);
        $board = $world->board();
        $world->task($board, 'One');
        $world->task($board, 'Two');

        self::assertThrown(LimitReached::class, 'A board holds at most 2 tasks.', static fn (): Task => $world->tasks->create('bob', $board->id(), 'Three'));
        self::assertSame(2, $world->repository->countTasks($board->id()));

        $repository = new InMemoryTaskRepository();
        self::assertInstanceOf(Tasks::class, new Tasks($repository, new TeamRules(), new MockClock(), null, 1));
        self::assertInstanceOf(Tasks::class, new Tasks($repository, new TeamRules(), new MockClock(), null, 10_000));

        foreach ([0, 10_001] as $max) {
            self::assertThrown(InvalidTask::class, 'A board holds 1 to 10000 tasks at most.', static fn (): Tasks => new Tasks($repository, new TeamRules(), new MockClock(), null, $max));
        }
    }

    public function testAColumnAtItsLimitTakesNoNewTask(): void
    {
        $this->world->tasks->create('bob', $this->board->id(), 'One', $this->doing);
        $this->world->tasks->create('bob', $this->board->id(), 'Two', $this->doing);

        self::assertThrown(LimitReached::class, 'The column "In progress" holds at most 2 tasks in progress.', fn (): Task => $this->world->tasks->create('bob', $this->board->id(), 'Three', $this->doing));
        self::assertSame(2, $this->world->repository->countColumn($this->board->id(), $this->doing));
    }

    public function testATaskIsSeenOnTheBoardsOfTheMembersTeams(): void
    {
        $task = $this->world->task($this->board);

        self::assertSame($task->id(), $this->world->tasks->get('cat', $task->id())->id());
        self::assertThrown(TaskNotFound::class, 'No task "'.$task->id().'".', fn (): Task => $this->world->tasks->get('dan', $task->id()));
        self::assertThrown(TaskNotFound::class, 'No task "01JKT00000000000000000000Z".', fn (): Task => $this->world->tasks->get('bob', '01JKT00000000000000000000Z'));
        self::assertThrown(InvalidTask::class, 'The task identifier', fn (): Task => $this->world->tasks->get('bob', 'x'));
        self::assertThrown(InvalidTask::class, 'A member is', fn (): Task => $this->world->tasks->get('', $task->id()));

        $orphan = new Task('01JKT00000000000000000000Y', '01JKB00000000000000000000Y', $this->todo, 'Orphan', null, new DateTimeImmutable());
        $this->world->repository->insertTask($orphan);
        self::assertThrown(TaskNotFound::class, 'No task "01JKT00000000000000000000Y".', fn (): Task => $this->world->tasks->get('bob', $orphan->id()));
    }

    public function testEditingSchedulingAndRepeating(): void
    {
        $task = $this->world->task($this->board);

        self::assertSame('Rent the hall', $this->world->tasks->edit('cat', $task->id(), 'Rent the hall', 'Ask twice')->title());
        self::assertSame('Ask twice', $this->stored($task->id())->description());
        self::assertSame('', $this->world->tasks->edit('cat', $task->id(), 'Rent the hall')->description());

        $due = new DateTimeImmutable('2026-12-10 12:00:00 UTC');
        self::assertEquals($due, $this->world->tasks->schedule('cat', $task->id(), $due)->dueAt());

        $repeating = $this->world->tasks->repeat('cat', $task->id(), 'rrule:freq=weekly;byday=th');
        self::assertSame('FREQ=WEEKLY;BYDAY=TH', $repeating->rule());
        self::assertEquals($due, $repeating->repeatFrom());
        self::assertSame('FREQ=WEEKLY;BYDAY=TH', $this->stored($task->id())->rule());
        self::assertThrown(InvalidTask::class, '"FREQ=HOURLY" is not a recurrence rule', fn (): Task => $this->world->tasks->repeat('cat', $task->id(), 'FREQ=HOURLY'));
        self::assertThrown(InvalidTask::class, 'stop the repeat first', fn (): Task => $this->world->tasks->schedule('cat', $task->id(), null));

        self::assertNull($this->world->tasks->repeat('cat', $task->id(), null)->rule());
        self::assertNull($this->world->tasks->schedule('cat', $task->id(), null)->dueAt());
        self::assertThrown(InvalidTask::class, 'A repeating task has a due date', fn (): Task => $this->world->tasks->repeat('cat', $task->id(), 'FREQ=DAILY'));
        self::assertThrown(TaskNotFound::class, null, fn (): Task => $this->world->tasks->edit('dan', $task->id(), 'Mine'));
        self::assertSame(6, $this->stored($task->id())->revision());
    }

    public function testAnUntilIsReadOnTheBoardsWallClock(): void
    {
        $board = $this->world->board('Toronto', 'America/Toronto');
        $task = $this->world->task($board);
        $this->world->tasks->schedule('bob', $task->id(), new DateTimeImmutable('2026-12-10 12:00:00 UTC'));

        self::assertSame('FREQ=DAILY;UNTIL=20261231T050000Z', $this->world->tasks->repeat('bob', $task->id(), 'FREQ=DAILY;UNTIL=20261231T000000')->rule());
    }

    public function testMovingWithinAColumn(): void
    {
        $one = $this->world->task($this->board, 'One');
        $two = $this->world->task($this->board, 'Two');
        $three = $this->world->task($this->board, 'Three');

        $moved = $this->world->tasks->move('cat', $three->id(), $this->todo, 0);
        self::assertSame(0, $moved->position());
        self::assertSame(['Three@0', 'One@1', 'Two@2'], $this->world->titles($this->board, 0));
        self::assertSame([], $this->world->events->take());

        $this->world->tasks->move('cat', $three->id(), $this->todo, 9);
        self::assertSame(['One@0', 'Two@1', 'Three@2'], $this->world->titles($this->board, 0));

        $this->world->tasks->move('cat', $one->id(), $this->todo, 1);
        self::assertSame(['Two@0', 'One@1', 'Three@2'], $this->world->titles($this->board, 0));
        self::assertSame(3, $this->stored($two->id())->revision());

        $this->world->tasks->move('cat', $one->id(), $this->todo, 1);
        self::assertSame(['Two@0', 'One@1', 'Three@2'], $this->world->titles($this->board, 0));
        self::assertThrown(InvalidTask::class, 'A place in a column starts at 0.', fn (): Task => $this->world->tasks->move('cat', $one->id(), $this->todo, -1));
    }

    public function testMovingToAnotherColumn(): void
    {
        $one = $this->world->task($this->board, 'One');
        $two = $this->world->task($this->board, 'Two');
        $three = $this->world->task($this->board, 'Three');
        $busy = $this->world->task($this->board, 'Busy', $this->doing);

        $moved = $this->world->tasks->move('cat', $one->id(), $this->doing, 0);

        self::assertSame($this->doing, $moved->columnId());
        self::assertSame(['Two@0', 'Three@1'], $this->world->titles($this->board, 0));
        self::assertSame(['One@0', 'Busy@1'], $this->world->titles($this->board, 1));
        self::assertEquals([new TaskMoved($one->id(), $this->board->id(), $this->todo, $this->doing, 'cat')], $this->world->events->take());
        self::assertFalse($moved->isCompleted());

        self::assertThrown(LimitReached::class, 'The column "In progress" holds at most 2 tasks in progress.', fn (): Task => $this->world->tasks->move('cat', $two->id(), $this->doing, 0));
        self::assertSame(['Two@0', 'Three@1'], $this->world->titles($this->board, 0));

        $this->world->tasks->move('cat', $busy->id(), $this->doing, 0);
        self::assertSame(['Busy@0', 'One@1'], $this->world->titles($this->board, 1));
        self::assertThrown(ColumnNotFound::class, null, fn (): Task => $this->world->tasks->move('cat', $three->id(), '01JKC0000000000000000000ZZ', 0));
        self::assertThrown(TaskNotFound::class, null, fn (): Task => $this->world->tasks->move('dan', $three->id(), $this->doing, 0));
    }

    public function testATaskThatEntersADoneColumnIsCompletedAndOneThatLeavesItIsReopened(): void
    {
        $task = $this->world->task($this->board);
        $this->world->tasks->assign('ana', $task->id(), 'cat');
        $this->world->events->take();

        $done = $this->world->tasks->move('bob', $task->id(), $this->done, 0);
        self::assertTrue($done->isCompleted());
        self::assertSame(['Book the hall@0'], $this->world->titles($this->board, 2));
        self::assertEquals([
            new TaskMoved($task->id(), $this->board->id(), $this->todo, $this->done, 'bob'),
            new TaskCompleted($task->id(), $this->board->id(), 'bob'),
        ], $this->world->events->take());

        $this->world->tasks->move('bob', $task->id(), $this->done, 0);
        self::assertSame([], $this->world->events->take());

        $open = $this->world->tasks->move('bob', $task->id(), $this->doing, 0);
        self::assertFalse($open->isCompleted());
        self::assertSame(['cat' => null], $open->assignees());
        self::assertEquals([
            new TaskMoved($task->id(), $this->board->id(), $this->done, $this->doing, 'bob'),
            new TaskReopened($task->id(), $this->board->id(), 'bob'),
        ], $this->world->events->take());
    }

    public function testADoneColumnHasNoLimitAndADoneTaskBetweenOpenColumnsStaysDone(): void
    {
        $board = $this->world->boards->create('ana', 'crew', 'Plain', 'UTC', [['name' => 'A'], ['name' => 'B']]);
        $task = $this->world->task($board);
        $this->world->tasks->complete('bob', $task->id());
        $this->world->events->take();

        $moved = $this->world->tasks->move('bob', $task->id(), World::column($board, 1), 0);
        self::assertTrue($moved->isCompleted());
        self::assertSame(World::column($board, 1), $moved->columnId());
        self::assertCount(1, $this->world->events->take());
    }

    public function testAssigning(): void
    {
        $task = $this->world->task($this->board);

        $assigned = $this->world->tasks->assign('bob', $task->id(), 'cat');
        self::assertSame(['cat' => null], $assigned->assignees());
        self::assertSame(['cat' => null], $this->stored($task->id())->assignees());
        self::assertEquals([new TaskAssigned($task->id(), $this->board->id(), 'cat', 'bob')], $this->world->events->take());

        $this->world->tasks->assign('bob', $task->id(), 'cat');
        self::assertSame([], $this->world->events->take());
        self::assertSame(1, $this->stored($task->id())->revision());

        self::assertThrown(NotAllowed::class, 'A task is assigned to a member of its team.', fn (): Task => $this->world->tasks->assign('bob', $task->id(), 'dan'));
        self::assertThrown(TaskNotFound::class, null, fn (): Task => $this->world->tasks->assign('dan', $task->id(), 'cat'));
    }

    public function testASharedTaskIsDoneOnceEveryAssigneeHasFinished(): void
    {
        $task = $this->world->task($this->board);
        $this->world->tasks->assign('bob', $task->id(), 'cat');
        $this->world->tasks->assign('bob', $task->id(), 'bob');
        $this->world->events->take();

        $half = $this->world->tasks->finish('cat', $task->id());
        self::assertFalse($half->isCompleted());
        self::assertSame('2026-12-07T09:00:00+00:00', $half->assignees()['cat']?->format(\DATE_ATOM));
        self::assertEquals([new AssigneeFinished($task->id(), $this->board->id(), 'cat')], $this->world->events->take());
        self::assertSame(['Book the hall@0'], $this->world->titles($this->board, 0));

        $this->world->tasks->finish('cat', $task->id());
        self::assertSame([], $this->world->events->take());

        $all = $this->world->tasks->finish('bob', $task->id());
        self::assertTrue($all->isCompleted());
        self::assertSame($this->done, $all->columnId());
        self::assertSame([], $this->world->titles($this->board, 0));
        self::assertSame(['Book the hall@0'], $this->world->titles($this->board, 2));
        self::assertEquals([
            new AssigneeFinished($task->id(), $this->board->id(), 'bob'),
            new TaskCompleted($task->id(), $this->board->id(), 'bob'),
        ], $this->world->events->take());

        self::assertThrown(InvalidTask::class, 'Only an assignee finishes their share of a task.', fn (): Task => $this->world->tasks->finish('ana', $task->id()));
    }

    public function testAnAssigneeWhoFinishesADoneTaskLeavesItAsItIs(): void
    {
        $task = $this->world->task($this->board);
        $this->world->tasks->assign('bob', $task->id(), 'cat');
        $this->world->tasks->complete('bob', $task->id());
        $this->world->events->take();

        $finished = $this->world->tasks->finish('cat', $task->id());
        self::assertTrue($finished->isCompleted());
        self::assertEquals([new AssigneeFinished($task->id(), $this->board->id(), 'cat')], $this->world->events->take());
    }

    public function testTakingOffTheLastAssigneeWhoHadNotFinishedCompletesTheTask(): void
    {
        $task = $this->world->task($this->board);
        $this->world->tasks->assign('bob', $task->id(), 'cat');
        $this->world->tasks->assign('bob', $task->id(), 'bob');
        $this->world->tasks->finish('bob', $task->id());
        $this->world->events->take();

        $done = $this->world->tasks->unassign('ana', $task->id(), 'cat');
        self::assertTrue($done->isCompleted());
        self::assertSame(['bob'], array_keys($this->stored($task->id())->assignees()));
        self::assertEquals([
            new TaskUnassigned($task->id(), $this->board->id(), 'cat', 'ana'),
            new TaskCompleted($task->id(), $this->board->id(), 'ana'),
        ], $this->world->events->take());

        $this->world->tasks->unassign('ana', $task->id(), 'cat');
        self::assertSame([], $this->world->events->take());

        $other = $this->world->task($this->board, 'Other');
        $this->world->tasks->assign('bob', $other->id(), 'cat');
        $this->world->events->take();

        $left = $this->world->tasks->unassign('bob', $other->id(), 'cat');
        self::assertFalse($left->isCompleted());
        self::assertSame([], $this->stored($other->id())->assignees());
        self::assertEquals([new TaskUnassigned($other->id(), $this->board->id(), 'cat', 'bob')], $this->world->events->take());

        $third = $this->world->task($this->board, 'Third');
        $this->world->tasks->assign('bob', $third->id(), 'cat');
        $this->world->tasks->assign('bob', $third->id(), 'bob');
        $this->world->tasks->finish('bob', $third->id());
        $this->world->tasks->finish('cat', $third->id());
        $this->world->events->take();
        $this->world->tasks->unassign('bob', $third->id(), 'cat');
        self::assertEquals([new TaskUnassigned($third->id(), $this->board->id(), 'cat', 'bob')], $this->world->events->take());
    }

    public function testCompletingAndReopening(): void
    {
        $one = $this->world->task($this->board, 'One');
        $two = $this->world->task($this->board, 'Two');
        $this->world->task($this->board, 'Late', $this->done);
        $this->world->clock->sleep(3600);

        $done = $this->world->tasks->complete('ana', $one->id());
        self::assertTrue($done->isCompleted());
        self::assertSame('2026-12-07T10:00:00+00:00', $done->completedAt()?->format(\DATE_ATOM));
        self::assertSame(['Two@0'], $this->world->titles($this->board, 0));
        self::assertSame(['Late@0', 'One@1'], $this->world->titles($this->board, 2));
        self::assertEquals([new TaskCompleted($one->id(), $this->board->id(), 'ana')], $this->world->events->take());

        $this->world->tasks->complete('ana', $one->id());
        self::assertSame([], $this->world->events->take());

        $this->world->tasks->reopen('ana', $two->id());
        self::assertSame([], $this->world->events->take());

        $open = $this->world->tasks->reopen('cat', $one->id());
        self::assertFalse($open->isCompleted());
        self::assertSame($this->todo, $open->columnId());
        self::assertSame(['Two@0', 'One@1'], $this->world->titles($this->board, 0));
        self::assertSame(['Late@0'], $this->world->titles($this->board, 2));
        self::assertEquals([new TaskReopened($one->id(), $this->board->id(), 'cat')], $this->world->events->take());
    }

    public function testReopeningATaskDoneInAnOpenColumnLeavesItThere(): void
    {
        $board = $this->world->boards->create('ana', 'crew', 'Plain', 'UTC', [['name' => 'A'], ['name' => 'B']]);
        $task = $this->world->task($board, 'T', World::column($board, 1));
        $this->world->tasks->complete('bob', $task->id());

        $open = $this->world->tasks->reopen('bob', $task->id());
        self::assertFalse($open->isCompleted());
        self::assertSame(World::column($board, 1), $open->columnId());
        self::assertSame(['T@0'], $this->world->titles($board, 1));
    }

    public function testReopeningIntoAFullColumnIsRefused(): void
    {
        $board = $this->world->boards->create('ana', 'crew', 'Tight', 'UTC', [['name' => 'Doing', 'wip' => 1], ['name' => 'Done', 'done' => true]]);
        $done = $this->world->task($board, 'Done', World::column($board, 1));
        $this->world->task($board, 'Busy');

        self::assertThrown(LimitReached::class, 'The column "Doing" holds at most 1 tasks in progress.', fn (): Task => $this->world->tasks->reopen('bob', $done->id()));
        self::assertTrue($this->stored($done->id())->isCompleted());
    }

    public function testRemoving(): void
    {
        $one = $this->world->task($this->board, 'One');
        $this->world->task($this->board, 'Two');
        $this->world->task($this->board, 'Three');

        $this->world->tasks->remove('cat', $one->id());

        self::assertNull($this->world->repository->task($one->id()));
        self::assertSame(['Two@0', 'Three@1'], $this->world->titles($this->board, 0));
        self::assertEquals([new TaskRemoved($one->id(), $this->board->id(), 'cat')], $this->world->events->take());
        self::assertThrown(TaskNotFound::class, null, fn () => $this->world->tasks->remove('cat', $one->id()));
    }

    public function testARepeatingTaskDoneHasItsNextOccurrence(): void
    {
        $task = $this->world->task($this->board, 'Weekly report');
        $this->world->tasks->schedule('bob', $task->id(), new DateTimeImmutable('2026-12-03 17:00:00 UTC'));
        $this->world->tasks->repeat('bob', $task->id(), 'FREQ=WEEKLY');
        $this->world->tasks->assign('bob', $task->id(), 'cat');
        $this->world->task($this->board, 'Other');
        $this->world->events->take();

        $done = $this->world->tasks->finish('cat', $task->id());

        self::assertTrue($done->isCompleted());
        self::assertFalse($done->repeats());
        self::assertFalse($this->stored($task->id())->repeats());

        $events = $this->world->events->take();
        self::assertCount(3, $events);
        self::assertEquals(new TaskCompleted($task->id(), $this->board->id(), 'cat'), $events[1]);
        self::assertInstanceOf(TaskRecurred::class, $events[2]);
        self::assertSame($task->id(), $events[2]->taskId);
        self::assertSame($this->board->id(), $events[2]->boardId);

        $next = $this->stored($events[2]->nextTaskId);
        self::assertSame('Weekly report', $next->title());
        self::assertSame('2026-12-10T17:00:00+00:00', $next->dueAt()?->format(\DATE_ATOM));
        self::assertSame('FREQ=WEEKLY', $next->rule());
        self::assertSame('2026-12-03T17:00:00+00:00', $next->repeatFrom()?->format(\DATE_ATOM));
        self::assertSame(['cat' => null], $next->assignees());
        self::assertSame($this->todo, $next->columnId());
        self::assertSame(['Other@0', 'Weekly report@1'], $this->world->titles($this->board, 0));
    }

    public function testTheOccurrencesMissedWhileLateAreSkipped(): void
    {
        $task = $this->world->task($this->board, 'Weekly report');
        $this->world->tasks->schedule('bob', $task->id(), new DateTimeImmutable('2026-11-19 17:00:00 UTC'));
        $this->world->tasks->repeat('bob', $task->id(), 'FREQ=WEEKLY');
        $this->world->events->take();

        $this->world->tasks->complete('bob', $task->id());

        $recurred = array_last($this->world->events->take());
        self::assertInstanceOf(TaskRecurred::class, $recurred);
        self::assertSame('2026-12-10T17:00:00+00:00', $this->stored($recurred->nextTaskId)->dueAt()?->format(\DATE_ATOM));
    }

    public function testARepeatKeepsTheWallClockOfTheBoard(): void
    {
        $board = $this->world->board('Toronto', 'America/Toronto');
        $task = $this->world->task($board, 'Monthly');
        $this->world->tasks->schedule('bob', $task->id(), new DateTimeImmutable('2026-10-30 09:00:00', new DateTimeZone('America/Toronto')));
        $this->world->tasks->repeat('bob', $task->id(), 'FREQ=WEEKLY');
        $this->world->clock->modify('2026-10-30 12:00:00 UTC');
        $this->world->events->take();

        $this->world->tasks->complete('bob', $task->id());

        $recurred = array_last($this->world->events->take());
        self::assertInstanceOf(TaskRecurred::class, $recurred);
        self::assertSame('2026-11-06T14:00:00+00:00', $this->stored($recurred->nextTaskId)->dueAt()?->format(\DATE_ATOM));
    }

    public function testARuleThatEndedCreatesNoMoreOccurrence(): void
    {
        $task = $this->world->task($this->board, 'Twice');
        $this->world->tasks->schedule('bob', $task->id(), new DateTimeImmutable('2026-12-07 17:00:00 UTC'));
        $this->world->tasks->repeat('bob', $task->id(), 'FREQ=DAILY;COUNT=2');
        $this->world->events->take();

        $this->world->tasks->complete('bob', $task->id());

        $recurred = array_last($this->world->events->take());
        self::assertInstanceOf(TaskRecurred::class, $recurred);
        $this->world->clock->modify('2026-12-08 18:00:00 UTC');

        $last = $this->world->tasks->complete('bob', $recurred->nextTaskId);
        self::assertFalse($last->repeats());
        self::assertEquals([new TaskCompleted($recurred->nextTaskId, $this->board->id(), 'bob')], $this->world->events->take());
        self::assertSame(2, $this->world->repository->countTasks($this->board->id()));
    }

    public function testTheNextOccurrenceNeedsRoomOnTheBoard(): void
    {
        $world = new World(maxTasks: 1);
        $board = $world->board();
        $task = $world->task($board);
        $world->tasks->schedule('bob', $task->id(), new DateTimeImmutable('2026-12-08 10:00:00 UTC'));
        $world->tasks->repeat('bob', $task->id(), 'FREQ=DAILY');

        self::assertThrown(LimitReached::class, 'A board holds at most 1 tasks.', static fn (): Task => $world->tasks->complete('bob', $task->id()));
        self::assertFalse($world->repository->task($task->id())?->isCompleted());
    }

    public function testTheNextOccurrenceEntersTheOpenColumnEvenWhenFull(): void
    {
        $board = $this->world->boards->create('ana', 'crew', 'Tight', 'UTC', [['name' => 'Doing', 'wip' => 1], ['name' => 'Done', 'done' => true]]);
        $task = $this->world->task($board);
        $this->world->tasks->schedule('bob', $task->id(), new DateTimeImmutable('2026-12-08 10:00:00 UTC'));
        $this->world->tasks->repeat('bob', $task->id(), 'FREQ=DAILY');
        $this->world->task($board, 'Filler', World::column($board, 1));
        $this->world->tasks->move('bob', $this->world->repository->column($board->id(), World::column($board, 1))[0]->id(), World::column($board, 1), 0);

        $this->world->tasks->complete('bob', $task->id());
        self::assertSame(['Book the hall@0'], $this->world->titles($board, 0));
    }

    public function testAChangeLostToAnotherWritesNothingAndDispatchesNothing(): void
    {
        $task = $this->world->task($this->board);
        $stale = $this->stored($task->id());
        $this->world->tasks->edit('bob', $task->id(), 'Fresh');
        $stale->retitle('Stale');
        $this->world->events->take();

        self::assertThrown(ConcurrentChange::class, null, fn () => $this->world->repository->updateTask($stale));
        self::assertSame('Fresh', $this->stored($task->id())->title());
    }

    public function testReopeningMovesUpTheDoneTasksBelow(): void
    {
        $one = $this->world->task($this->board, 'One', $this->done);
        $this->world->task($this->board, 'Two', $this->done);

        $this->world->tasks->reopen('bob', $one->id());

        self::assertSame(['Two@0'], $this->world->titles($this->board, 2));
        self::assertSame(0, $this->stored($one->id())->position());
        self::assertSame(['One@0'], $this->world->titles($this->board, 0));
    }

    public function testEveryChangeOfPlacesWritesTheBoardFirst(): void
    {
        $revision = fn (): int => $this->world->repository->board($this->board->id())?->revision() ?? -1;
        $one = $this->world->task($this->board, 'One');
        $two = $this->world->task($this->board, 'Two');
        $three = $this->world->task($this->board, 'Three');
        $four = $this->world->task($this->board, 'Four');
        $this->world->tasks->assign('bob', $two->id(), 'cat');
        $this->world->tasks->assign('bob', $three->id(), 'cat');
        $this->world->tasks->assign('bob', $three->id(), 'bob');
        $this->world->tasks->finish('bob', $three->id());

        $before = $revision();

        $this->world->tasks->move('bob', $one->id(), $this->todo, 1);
        self::assertSame($before + 1, $revision());

        $this->world->tasks->complete('bob', $one->id());
        self::assertSame($before + 2, $revision());

        $this->world->tasks->finish('cat', $two->id());
        self::assertSame($before + 3, $revision());

        $this->world->tasks->unassign('bob', $three->id(), 'cat');
        self::assertSame($before + 4, $revision());

        $this->world->tasks->reopen('bob', $one->id());
        self::assertSame($before + 5, $revision());

        $this->world->tasks->remove('bob', $four->id());
        self::assertSame($before + 6, $revision());

        $this->world->tasks->edit('bob', $one->id(), 'Only the task');
        self::assertSame($before + 6, $revision());
    }

    public function testTheTasksWorkWithoutADispatcher(): void
    {
        $tasks = new Tasks($this->world->repository, $this->world->policy, $this->world->clock);
        $task = $tasks->create('bob', $this->board->id(), 'Quiet');

        self::assertSame('Quiet', $tasks->complete('bob', $task->id())->title());
        self::assertSame([], $this->world->events->take());
    }
}
