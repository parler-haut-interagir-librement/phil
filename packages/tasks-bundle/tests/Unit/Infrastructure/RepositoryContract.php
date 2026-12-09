<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface;
use Phil\TasksBundle\Domain\Exception\ConcurrentChange;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\ChecklistItem;
use Phil\TasksBundle\Domain\ValueObject\Column;
use Phil\TasksBundle\Domain\ValueObject\Link;
use Phil\TasksBundle\Domain\ValueObject\Target;
use Phil\TasksBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\TestCase;

/**
 * What every repository does, whatever keeps the rows.
 */
abstract class RepositoryContract extends TestCase
{
    use AssertsThrown;

    protected const string B1 = '01JKB00000000000000000000A';

    protected const string B2 = '01JKB00000000000000000000B';

    protected const string B3 = '01JKB00000000000000000000C';

    protected const string T1 = '01JKT00000000000000000000A';

    protected const string T2 = '01JKT00000000000000000000B';

    protected const string T3 = '01JKT00000000000000000000C';

    protected const string T4 = '01JKT00000000000000000000D';

    protected const string TODO = '01JKC0000000000000000000T0';

    protected const string DONE = '01JKC0000000000000000000F0';

    abstract protected function store(): TaskRepositoryInterface;

    protected static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time.' UTC');
    }

    protected function board(string $id, string $team = 'crew', string $name = 'Convention', ?string $createdBy = 'ana', bool $archived = false): Board
    {
        $board = new Board($id, $team, $name, 'America/Toronto', [new Column(self::TODO, 'To do', 3), new Column(self::DONE, 'Done', done: true)], $createdBy, self::at('2026-12-07 09:00'));

        if ($archived) {
            $board->archive(self::at('2026-12-08 09:00'));
        }

        $this->store()->insertBoard($board);

        return $board;
    }

    /**
     * @param list<string> $assignees
     */
    protected function task(string $id, string $boardId = self::B1, string $columnId = self::TODO, int $position = 0, ?string $due = null, array $assignees = [], ?string $createdBy = 'bob', bool $completed = false, ?Target $link = null): Task
    {
        $task = new Task($id, $boardId, $columnId, 'Task '.$id, $createdBy, self::at('2026-12-07 09:00'));
        $task->place($columnId, $position);
        $task->schedule(null === $due ? null : self::at($due));
        array_map($task->assign(...), $assignees);

        if ($completed) {
            $task->complete(self::at('2026-12-07 10:00'));
        }

        if ($link instanceof Target) {
            $task->link(new Link($link, 'Linked'));
        }

        $this->store()->insertTask($task);

        return $task;
    }

    /**
     * @param list<Task>|list<Board> $objects
     *
     * @return list<string>
     */
    protected static function ids(array $objects): array
    {
        return array_map(static fn (Board|Task $object): string => $object->id(), $objects);
    }

    public function testABoardIsKeptAsItWas(): void
    {
        $board = new Board(self::B1, 'crew', 'Été', 'America/Toronto', [new Column(self::TODO, 'To do', 3), new Column(self::DONE, 'Done', done: true)], null, self::at('2026-12-07 09:00'));
        $board->archive(self::at('2026-12-08 09:30'));
        $this->store()->insertBoard($board);
        $kept = $this->store()->board(self::B1);

        self::assertNotNull($kept);
        self::assertNotSame($board, $kept);
        self::assertSame('crew', $kept->team());
        self::assertSame('Été', $kept->name());
        self::assertSame('America/Toronto', $kept->timezone());
        self::assertEquals($board->columns(), $kept->columns());
        self::assertNull($kept->createdBy());
        self::assertSame('2026-12-07T09:00:00+00:00', $kept->createdAt()->format(\DATE_ATOM));
        self::assertSame('2026-12-08T09:30:00+00:00', $kept->archivedAt()?->format(\DATE_ATOM));
        self::assertSame(0, $kept->revision());
        self::assertNull($this->store()->board(self::B2));
    }

    public function testABoardIsWrittenAtItsRevisionOnly(): void
    {
        $this->board(self::B1);
        $first = $this->store()->board(self::B1);
        $second = $this->store()->board(self::B1);
        self::assertNotNull($first);
        self::assertNotNull($second);

        $first->rename('Festival');
        $first->addColumn(new Column('01JKC0000000000000000000D0', 'Doing', 2), 1);
        $this->store()->updateBoard($first);
        self::assertSame(1, $first->revision());

        $second->rename('Fair');
        self::assertThrown(ConcurrentChange::class, 'The board "01JKB00000000000000000000A" changed while it was being written; nothing was written.', fn () => $this->store()->updateBoard($second));
        self::assertSame(0, $second->revision());

        $kept = $this->store()->board(self::B1);
        self::assertSame('Festival', $kept?->name());
        self::assertSame(['To do', 'Doing', 'Done'], array_map(static fn (Column $column): string => $column->name, $kept->columns()));
        self::assertSame(1, $kept->revision());

        self::assertThrown(ConcurrentChange::class, null, fn () => $this->store()->updateBoard(new Board(self::B2, 'crew', 'N', 'UTC', [new Column(self::TODO, 'T')], null, self::at('2026-12-07'))));
    }

    public function testTheBoardsOfATeam(): void
    {
        $this->board(self::B3, name: 'beta');
        $this->board(self::B1, name: 'Alpha');
        $this->board(self::B2, name: 'Gamma', archived: true);
        $this->board('01JKB00000000000000000000D', team: 'other', name: 'Alpha');
        $this->board('01JKB00000000000000000000E', name: 'BETA');

        self::assertSame([self::B1, self::B3, '01JKB00000000000000000000E'], self::ids($this->store()->boards('crew', false)));
        self::assertSame([self::B2], self::ids($this->store()->boards('crew', true)));
        self::assertSame([], $this->store()->boards('nobody', false));
        self::assertSame(4, $this->store()->countBoards('crew'));
        self::assertSame(0, $this->store()->countBoards('nobody'));
    }

    public function testTheBoardsAreSortedByTheirNameWhateverItsCase(): void
    {
        $this->board(self::B1, name: 'Éb');
        $this->board(self::B2, name: 'éa');

        self::assertSame([self::B2, self::B1], self::ids($this->store()->boards('crew', false)));
    }

    public function testTwoBoardsAtTheSameRevisionAreWrittenOneByOne(): void
    {
        $this->board(self::B1);
        $this->board(self::B2);
        $first = $this->store()->board(self::B1);
        self::assertNotNull($first);
        $first->rename('Renamed');
        $this->store()->updateBoard($first);

        self::assertSame('Convention', $this->store()->board(self::B2)?->name());
        self::assertSame(0, $this->store()->board(self::B2)->revision());
        self::assertSame(1, $this->store()->board(self::B1)?->revision());
    }

    public function testTwoTasksAtTheSameRevisionAreWrittenOneByOne(): void
    {
        $this->task(self::T1);
        $this->task(self::T2);
        $first = $this->store()->task(self::T1);
        self::assertNotNull($first);
        $first->retitle('Renamed');
        $this->store()->updateTask($first);
        $first->retitle('Again');
        $this->store()->updateTask($first);

        self::assertSame('Task '.self::T2, $this->store()->task(self::T2)?->title());
        self::assertSame(0, $this->store()->task(self::T2)->revision());
        self::assertSame('Again', $this->store()->task(self::T1)?->title());
        self::assertSame(2, $this->store()->task(self::T1)->revision());
    }

    public function testWhatIsReadIsACopy(): void
    {
        $this->board(self::B1);
        $this->task(self::T1, assignees: ['cat']);

        $this->store()->boards('crew', false)[0]->rename('Changed');
        $this->store()->boardsCreatedBy('ana', null, 10)[0]->rename('Changed');
        $this->store()->assignedTo('cat', false, 10, 0)[0]->retitle('Changed');

        self::assertSame('Convention', $this->store()->board(self::B1)?->name());
        self::assertSame('Task '.self::T1, $this->store()->task(self::T1)?->title());
    }

    public function testThePlacesOfATaskNotKeptAreRefused(): void
    {
        $task = new Task(self::T4, self::B1, self::TODO, 'T', null, self::at('2026-12-07'));

        self::assertThrown(ConcurrentChange::class, 'The task "01JKT00000000000000000000D" changed', fn () => $this->store()->updatePlaces([$task]));
    }

    public function testThePlacesWrittenInAWorkThatThrowsAreUndone(): void
    {
        $this->task(self::T1);

        self::assertThrown(InvalidTask::class, 'refused', function (): void {
            $this->store()->transactional(function (): void {
                $task = $this->store()->task(self::T1);
                self::assertNotNull($task);
                $task->place(self::DONE, 3);
                $this->store()->updatePlaces([$task]);

                throw InvalidTask::because('refused');
            });
        });

        self::assertSame(self::TODO, $this->store()->task(self::T1)?->columnId());
        self::assertSame(0, $this->store()->task(self::T1)->position());
    }

    public function testTheBoardsAMemberCreated(): void
    {
        $this->board(self::B3);
        $this->board(self::B1);
        $this->board(self::B2, createdBy: 'bob');

        self::assertSame([self::B1, self::B3], self::ids($this->store()->boardsCreatedBy('ana', null, 10)));
        self::assertSame([self::B1], self::ids($this->store()->boardsCreatedBy('ana', null, 1)));
        self::assertSame([self::B3], self::ids($this->store()->boardsCreatedBy('ana', self::B1, 10)));
        self::assertSame([], $this->store()->boardsCreatedBy('ana', self::B3, 10));
    }

    public function testATaskIsKeptAsItWas(): void
    {
        $task = new Task(self::T1, self::B1, self::TODO, 'Book the hall', null, self::at('2026-12-07 09:00'));
        $task->place(self::DONE, 3);
        $task->describe("Call first\nthen sign — « vite »");
        $task->schedule(self::at('2026-12-10 11:00'));
        $task->repeat('FREQ=WEEKLY;BYDAY=TH', self::at('2026-12-03 11:00'));
        $task->assign('cat');
        $task->assign('42');
        $task->finish('cat', self::at('2026-12-08 08:15'));
        $task->link(new Link(new Target('room', 'hall-a'), 'Hall A', self::at('2026-12-09 07:00')));
        $task->link(new Link(new Target('supplier', 'é/7'), 'Tents & co'));
        $task->addItem('Call');
        $task->addItem('Sign');
        $task->checkItem(0, self::at('2026-12-08 08:00'));
        $task->complete(self::at('2026-12-09 10:00'));
        $this->store()->insertTask($task);

        $kept = $this->store()->task(self::T1);

        self::assertNotNull($kept);
        self::assertNotSame($task, $kept);
        self::assertSame(self::B1, $kept->boardId());
        self::assertSame(self::DONE, $kept->columnId());
        self::assertSame(3, $kept->position());
        self::assertSame('Book the hall', $kept->title());
        self::assertSame("Call first\nthen sign — « vite »", $kept->description());
        self::assertSame('2026-12-10T11:00:00+00:00', $kept->dueAt()?->format(\DATE_ATOM));
        self::assertSame('FREQ=WEEKLY;BYDAY=TH', $kept->rule());
        self::assertSame('2026-12-03T11:00:00+00:00', $kept->repeatFrom()?->format(\DATE_ATOM));
        self::assertEquals($task->assignees(), $kept->assignees());
        self::assertSame(['42', 'cat'], array_map(strval(...), array_keys($kept->assignees())));
        self::assertEquals($task->links(), $kept->links());
        self::assertEquals($task->items(), $kept->items());
        self::assertNull($kept->createdBy());
        self::assertSame('2026-12-07T09:00:00+00:00', $kept->createdAt()->format(\DATE_ATOM));
        self::assertSame('2026-12-09T10:00:00+00:00', $kept->completedAt()?->format(\DATE_ATOM));
        self::assertSame(0, $kept->revision());
        self::assertNull($this->store()->task(self::T2));

        $bare = $this->task(self::T2);
        self::assertEquals($bare, $this->store()->task(self::T2));
    }

    public function testATaskIsWrittenAtItsRevisionOnly(): void
    {
        $this->task(self::T1, assignees: ['cat'], link: new Target('room', '1'));
        $first = $this->store()->task(self::T1);
        $second = $this->store()->task(self::T1);
        self::assertNotNull($first);
        self::assertNotNull($second);

        $first->retitle('First');
        $first->unassign('cat');
        $first->assign('dan');
        $first->unlink(new Target('room', '1'));
        $first->link(new Link(new Target('room', '2'), 'Two'));
        $this->store()->updateTask($first);
        self::assertSame(1, $first->revision());

        $second->retitle('Second');
        self::assertThrown(ConcurrentChange::class, 'The task "01JKT00000000000000000000A" changed while it was being written; nothing was written.', fn () => $this->store()->updateTask($second));
        self::assertSame(0, $second->revision());

        self::assertSame('First', $this->store()->task(self::T1)?->title());
        self::assertSame([], $this->store()->assignedTo('cat', false, 10, 0));
        self::assertSame([self::T1], self::ids($this->store()->assignedTo('dan', false, 10, 0)));
        self::assertSame([], $this->store()->linkedTo(new Target('room', '1'), null, 10));
        self::assertSame([self::T1], self::ids($this->store()->linkedTo(new Target('room', '2'), null, 10)));

        self::assertThrown(ConcurrentChange::class, null, fn () => $this->store()->updateTask(new Task(self::T2, self::B1, self::TODO, 'T', null, self::at('2026-12-07'))));
        self::assertNull($this->store()->task(self::T2));
    }

    public function testThePlacesOfTasksAreWrittenAtTheirRevisionOnly(): void
    {
        $one = $this->task(self::T1, assignees: ['cat']);
        $two = $this->task(self::T2, position: 1);
        $one->place(self::DONE, 4);
        $one->retitle('Not written');

        $two->place(self::TODO, 0);
        $this->store()->updatePlaces([$one, $two]);
        $this->store()->updatePlaces([]);

        self::assertSame(1, $one->revision());
        self::assertSame(1, $two->revision());
        $kept = $this->store()->task(self::T1);
        self::assertSame(self::DONE, $kept?->columnId());
        self::assertSame(4, $kept->position());
        self::assertSame(1, $kept->revision());
        self::assertSame('Task '.self::T1, $kept->title());
        self::assertSame([self::T1], self::ids($this->store()->assignedTo('cat', false, 10, 0)));
        self::assertSame(0, $this->store()->task(self::T2)?->position());

        $stale = $this->task(self::T3);
        $fresh = $this->store()->task(self::T3);
        self::assertNotNull($fresh);
        $this->store()->updatePlaces([$fresh]);
        $stale->place(self::DONE, 9);

        self::assertThrown(ConcurrentChange::class, 'The task "01JKT00000000000000000000C" changed', fn () => $this->store()->updatePlaces([$stale]));
        self::assertSame(0, $stale->revision());
        self::assertSame(self::TODO, $this->store()->task(self::T3)?->columnId());
    }

    public function testRemovingATask(): void
    {
        $task = $this->task(self::T1, assignees: ['cat'], link: new Target('room', '1'));
        $this->task(self::T2, assignees: ['cat'], link: new Target('room', '1'));
        $this->store()->removeTask($task);

        self::assertNull($this->store()->task(self::T1));
        self::assertSame([self::T2], self::ids($this->store()->assignedTo('cat', false, 10, 0)));
        self::assertSame([self::T2], self::ids($this->store()->linkedTo(new Target('room', '1'), null, 10)));
    }

    public function testTheTasksOfABoardAndOfAColumn(): void
    {
        $this->task(self::T4, position: 0);
        $this->task(self::T1, columnId: self::DONE, position: 1);
        $this->task(self::T2, position: 1);
        $this->task(self::T3, columnId: self::DONE, position: 0);
        $this->task('01JKT00000000000000000000E', boardId: self::B2);
        $this->task('01JKT00000000000000000000F', position: 1);

        self::assertSame([self::T3, self::T1, self::T4, self::T2, '01JKT00000000000000000000F'], self::ids($this->store()->tasks(self::B1)));
        self::assertSame([self::T4, self::T2, '01JKT00000000000000000000F'], self::ids($this->store()->column(self::B1, self::TODO)));
        self::assertSame([self::T3, self::T1], self::ids($this->store()->column(self::B1, self::DONE)));
        self::assertSame([], $this->store()->column(self::B3, self::TODO));
        self::assertSame(5, $this->store()->countTasks(self::B1));
        self::assertSame(3, $this->store()->countColumn(self::B1, self::TODO));
        self::assertSame(2, $this->store()->countColumn(self::B1, self::DONE));
        self::assertSame(0, $this->store()->countColumn(self::B2, self::DONE));
        self::assertSame(0, $this->store()->countTasks(self::B3));
    }

    public function testTheTasksDueBetweenTwoMoments(): void
    {
        $this->task(self::T1, due: '2026-12-10 00:00');
        $this->task(self::T2, due: '2026-12-09 23:59');
        $this->task(self::T3, due: '2026-12-31 00:00');
        $this->task(self::T4, due: '2026-12-30 23:59');
        $this->task('01JKT00000000000000000000E');
        $this->task('01JKT00000000000000000000F', boardId: self::B2, due: '2026-12-15 00:00');
        $this->task('01JKT00000000000000000000G', due: '2026-12-10 00:00');

        self::assertSame([self::T1, '01JKT00000000000000000000G', self::T4], self::ids($this->store()->dueBetween(self::B1, self::at('2026-12-10 00:00'), self::at('2026-12-31 00:00'), 10)));
        self::assertSame([self::T1, '01JKT00000000000000000000G'], self::ids($this->store()->dueBetween(self::B1, self::at('2026-12-10 00:00'), self::at('2026-12-31 00:00'), 2)));
    }

    public function testTheTasksOfAnAssignee(): void
    {
        $this->task(self::T1, due: '2026-12-12 00:00', assignees: ['cat']);
        $this->task(self::T2, assignees: ['cat', 'bob']);
        $this->task(self::T3, due: '2026-12-10 00:00', assignees: ['cat']);
        $this->task(self::T4, due: '2026-12-10 00:00', assignees: ['cat'], completed: true);
        $this->task('01JKT00000000000000000000E', boardId: self::B2, assignees: ['bob']);
        $this->task('01JKT00000000000000000000F', assignees: ['cat']);
        $this->task('01JKT00000000000000000000G', due: '2026-12-11 00:00', createdBy: 'cat');

        self::assertSame([self::T3, self::T1, self::T2, '01JKT00000000000000000000F'], self::ids($this->store()->assignedTo('cat', false, 10, 0)));
        self::assertSame([self::T1, self::T2], self::ids($this->store()->assignedTo('cat', false, 2, 1)));
        self::assertSame([self::T4], self::ids($this->store()->assignedTo('cat', true, 10, 0)));
        self::assertSame([self::T2, '01JKT00000000000000000000E'], self::ids($this->store()->assignedTo('bob', false, 10, 0)));
        self::assertSame([], $this->store()->assignedTo('42', false, 10, 0));
    }

    public function testTheTasksOfATarget(): void
    {
        $hall = new Target('room', 'hall-a');
        $this->task(self::T3, link: $hall);
        $this->task(self::T1, link: $hall);
        $this->task(self::T2, link: new Target('room', 'hall-b'));
        $this->task(self::T4, boardId: self::B2, link: $hall);
        $this->task('01JKT00000000000000000000E', link: new Target('rooms', 'hall-a'));

        self::assertSame([self::T1, self::T3, self::T4], self::ids($this->store()->linkedTo($hall, null, 10)));
        self::assertSame([self::T1, self::T3], self::ids($this->store()->linkedTo($hall, null, 2)));
        self::assertSame([self::T3, self::T4], self::ids($this->store()->linkedTo($hall, self::T1, 10)));
        self::assertSame([], $this->store()->linkedTo($hall, self::T4, 10));
    }

    public function testTheTasksInvolvingAMember(): void
    {
        $this->task(self::T3, assignees: ['cat']);
        $this->task(self::T1, createdBy: 'cat');
        $this->task(self::T2, assignees: ['cat'], createdBy: 'cat');
        $this->task(self::T4);

        self::assertSame([self::T1, self::T2, self::T3], self::ids($this->store()->involving('cat', null, 10)));
        self::assertSame([self::T1, self::T2], self::ids($this->store()->involving('cat', null, 2)));
        self::assertSame([self::T3], self::ids($this->store()->involving('cat', self::T2, 10)));
        self::assertSame([], $this->store()->involving('dan', null, 10));
    }

    public function testAWorkThatThrowsWritesNothing(): void
    {
        $this->board(self::B1);
        $this->task(self::T1);

        self::assertSame('done', $this->store()->transactional(static fn (): string => 'done'));

        self::assertThrown(InvalidTask::class, 'refused', function (): void {
            $this->store()->transactional(function (): void {
                $this->board(self::B2);
                $task = $this->store()->task(self::T1);
                self::assertNotNull($task);
                $task->retitle('Changed');
                $this->store()->updateTask($task);
                $this->task(self::T2);

                throw InvalidTask::because('refused');
            });
        });

        self::assertNull($this->store()->board(self::B2));
        self::assertNull($this->store()->task(self::T2));
        self::assertSame('Task '.self::T1, $this->store()->task(self::T1)?->title());
        self::assertSame(0, $this->store()->task(self::T1)->revision());
    }

    public function testAnItemCheckedAndANumericMemberAreKept(): void
    {
        $task = new Task(self::T1, self::B1, self::TODO, 'T', '42', self::at('2026-12-07'));
        $task->assign('7');
        $task->addItem('Done item');
        $task->checkItem(0, self::at('2026-12-07 12:34:56'));
        $this->store()->insertTask($task);
        $kept = $this->store()->task(self::T1);

        self::assertNotNull($kept);
        self::assertTrue($kept->isAssigned('7'));
        self::assertSame('42', $kept->createdBy());
        self::assertSame([self::T1], self::ids($this->store()->assignedTo('7', false, 10, 0)));
        self::assertSame([self::T1], self::ids($this->store()->involving('42', null, 10)));
        self::assertEquals(new ChecklistItem('Done item', self::at('2026-12-07 12:34:56')), $kept->items()[0]);
    }
}
