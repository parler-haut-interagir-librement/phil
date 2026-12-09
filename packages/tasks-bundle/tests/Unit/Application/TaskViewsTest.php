<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\TasksBundle\Application\Access;
use Phil\TasksBundle\Application\BoardView;
use Phil\TasksBundle\Application\TaskViews;
use Phil\TasksBundle\Domain\Exception\BoardNotFound;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\Column;
use Phil\TasksBundle\Domain\ValueObject\Link;
use Phil\TasksBundle\Domain\ValueObject\Target;
use Phil\TasksBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\TasksBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskViews::class)]
#[CoversClass(BoardView::class)]
#[CoversClass(Access::class)]
final class TaskViewsTest extends TestCase
{
    use AssertsThrown;

    /**
     * @param list<Task> $tasks
     *
     * @return list<string>
     */
    private function titles(array $tasks): array
    {
        return array_map(static fn (Task $task): string => $task->title(), $tasks);
    }

    public function testTheBoard(): void
    {
        $world = new World();
        $board = $world->board();
        $world->task($board, 'One');
        $world->task($board, 'Two');
        $world->task($board, 'Busy', World::column($board, 1));
        $world->task($board, 'Also busy', World::column($board, 1));
        $world->tasks->move('bob', $world->task($board, 'First')->id(), World::column($board, 0), 0);

        $view = $world->views->board('cat', $board->id());
        [$todo, $doing, $done] = $view->board->columns();

        self::assertSame($board->id(), $view->board->id());
        self::assertSame(['First', 'One', 'Two'], $this->titles($view->tasks($todo)));
        self::assertSame(['Busy', 'Also busy'], $this->titles($view->tasks($doing)));
        self::assertSame([], $view->tasks($done));
        self::assertFalse($view->isFull($todo));
        self::assertTrue($view->isFull($doing));
        self::assertFalse($view->isFull($done));
        self::assertThrown(BoardNotFound::class, null, static fn (): BoardView => $world->views->board('dan', $board->id()));

        $world->boards->limitColumn('ana', $board->id(), World::column($board, 1), 3);
        $wider = $world->views->board('cat', $board->id());
        self::assertFalse($wider->isFull($wider->board->columns()[1]));
        self::assertFalse(new BoardView($board, [])->isFull(new Column(World::column($board, 1), 'In progress', 1)));
    }

    public function testTheCalendar(): void
    {
        $world = new World();
        $board = $world->board();

        foreach (['A' => '2026-12-01 00:00', 'B' => '2026-12-31 23:59:59', 'C' => '2027-01-01 00:00', 'D' => '2026-11-30 23:59:59', 'E' => '2026-12-15 12:00'] as $title => $due) {
            $world->tasks->schedule('bob', $world->task($board, $title)->id(), new DateTimeImmutable($due.' UTC'));
        }

        $world->task($board, 'No date');
        $month = $world->views->calendar('cat', $board->id(), new DateTimeImmutable('2026-12-01 00:00 UTC'), new DateTimeImmutable('2026-12-31 19:00:00-05:00'));

        self::assertSame(['A', 'E', 'B'], $this->titles($month));
        self::assertSame(['A'], $this->titles($world->views->calendar('cat', $board->id(), new DateTimeImmutable('2026-12-01 00:00 UTC'), new DateTimeImmutable('2027-01-01 00:00 UTC'), 1)));
        self::assertThrown(InvalidTask::class, 'A calendar ends after it starts.', static fn (): array => $world->views->calendar('cat', $board->id(), new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-01')));
        self::assertThrown(InvalidTask::class, 'A listing returns 1 to 200 rows', static fn (): array => $world->views->calendar('cat', $board->id(), new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-02'), 201));
        self::assertThrown(BoardNotFound::class, null, static fn (): array => $world->views->calendar('dan', $board->id(), new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-02')));
        self::assertCount(5, $world->views->calendar('cat', $board->id(), new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2027-02-01')));
    }

    public function testTheTasksOfAMember(): void
    {
        $world = new World();
        $board = $world->board();
        $theirs = $world->boards->create('dan', 'other', 'Theirs');

        $late = $world->task($board, 'Late');
        $world->tasks->schedule('bob', $late->id(), new DateTimeImmutable('2026-12-01 UTC'));
        $undated = $world->task($board, 'Undated');
        $done = $world->task($board, 'Done');
        $hidden = $world->tasks->create('dan', $theirs->id(), 'Hidden');

        foreach ([$late, $undated, $done] as $task) {
            $world->tasks->assign('bob', $task->id(), 'cat');
        }

        $world->tasks->complete('bob', $done->id());
        $world->policy->members['other'][] = 'cat';
        $world->tasks->assign('dan', $hidden->id(), 'cat');

        self::assertSame(['Late', 'Undated', 'Hidden'], $this->titles($world->views->assignedTo('cat')));
        self::assertSame(['Done'], $this->titles($world->views->assignedTo('cat', true)));
        self::assertSame(['Undated'], $this->titles($world->views->assignedTo('cat', false, 1, 1)));

        array_pop($world->policy->members['other']);
        self::assertSame(['Late', 'Undated'], $this->titles($world->views->assignedTo('cat')));
        self::assertThrown(InvalidTask::class, 'A member is', static fn (): array => $world->views->assignedTo(''));
        self::assertThrown(InvalidTask::class, 'A listing returns', static fn (): array => $world->views->assignedTo('cat', false, 0));
    }

    public function testAListingReturnsFiftyTasksUnlessAskedAndAsksThePolicyOncePerBoard(): void
    {
        $world = new World();
        $board = $world->board();
        $hall = new Target('room', 'hall-a');

        for ($i = 0; $i < 51; ++$i) {
            $task = $world->task($board, 'Task '.$i);
            $world->tasks->assign('bob', $task->id(), 'cat');
            $world->details->link('bob', $task->id(), $hall, 'Hall A');
        }

        $world->policy->asked = 0;
        self::assertCount(50, $world->views->assignedTo('cat'));
        self::assertSame(1, $world->policy->asked);
        self::assertCount(50, $world->views->linkedTo('cat', $hall));
        self::assertCount(51, $world->views->assignedTo('cat', false, 51));
        self::assertCount(51, $world->views->linkedTo('cat', $hall, null, 51));
    }

    public function testTheTasksOfATarget(): void
    {
        $world = new World();
        $board = $world->board();
        $theirs = $world->boards->create('dan', 'other', 'Theirs');
        $hall = new Target('room', 'hall-a');
        $first = $world->task($board, 'Chairs');
        $world->details->link('bob', $first->id(), $hall, 'Hall A');
        $hidden = $world->tasks->create('dan', $theirs->id(), 'Hidden');
        $world->details->link('dan', $hidden->id(), $hall, 'Hall A');
        $second = $world->task($board, 'Sound');
        $world->details->link('bob', $second->id(), $hall, 'Hall A');

        self::assertSame(['Chairs', 'Sound'], $this->titles($world->views->linkedTo('cat', $hall)));
        self::assertSame(['Chairs'], $this->titles($world->views->linkedTo('cat', $hall, null, 2)));
        self::assertSame(['Sound'], $this->titles($world->views->linkedTo('cat', $hall, $hidden->id())));
        self::assertSame(['Hidden'], $this->titles($world->views->linkedTo('dan', $hall)));
        self::assertThrown(InvalidTask::class, 'The task identifier', static fn (): array => $world->views->linkedTo('cat', $hall, 'x'));
        self::assertThrown(InvalidTask::class, 'A listing returns', static fn (): array => $world->views->linkedTo('cat', $hall, null, 201));
        self::assertThrown(InvalidTask::class, 'A member is', static fn (): array => $world->views->linkedTo('', $hall));

        $orphan = new Task('01JKT00000000000000000000Y', '01JKB00000000000000000000Y', World::column($board, 0), 'Orphan', null, new DateTimeImmutable());
        $orphan->link(new Link($hall, 'Hall A'));

        $world->repository->insertTask($orphan);
        self::assertSame(['Chairs', 'Sound'], $this->titles($world->views->linkedTo('cat', $hall)));
    }
}
