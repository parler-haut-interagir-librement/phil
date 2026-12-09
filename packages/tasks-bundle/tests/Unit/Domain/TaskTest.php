<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\ChecklistItem;
use Phil\TasksBundle\Domain\ValueObject\Link;
use Phil\TasksBundle\Domain\ValueObject\Target;
use Phil\TasksBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Task::class)]
#[CoversClass(Link::class)]
#[CoversClass(ChecklistItem::class)]
#[CoversClass(Target::class)]
final class TaskTest extends TestCase
{
    use AssertsThrown;

    private const string TASK = '01JKT00000000000000000000A';

    private const string NEXT = '01JKT00000000000000000000B';

    private const string BOARD = '01JKB00000000000000000000A';

    private const string TODO = '01JKC0000000000000000000T0';

    private const string DONE = '01JKC0000000000000000000F0';

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time);
    }

    private function task(): Task
    {
        return new Task(self::TASK, self::BOARD, self::TODO, ' Book the hall ', 'bob', self::at('2026-12-07 04:00:00-05:00'));
    }

    public function testATask(): void
    {
        $task = $this->task();

        self::assertSame(self::TASK, $task->id());
        self::assertSame(self::BOARD, $task->boardId());
        self::assertSame(self::TODO, $task->columnId());
        self::assertSame(0, $task->position());
        self::assertSame('Book the hall', $task->title());
        self::assertSame('', $task->description());
        self::assertNull($task->dueAt());
        self::assertNull($task->rule());
        self::assertNull($task->repeatFrom());
        self::assertFalse($task->repeats());
        self::assertSame([], $task->assignees());
        self::assertSame([], $task->links());
        self::assertSame([], $task->items());
        self::assertSame('bob', $task->createdBy());
        self::assertSame('2026-12-07T09:00:00+00:00', $task->createdAt()->format(\DATE_ATOM));
        self::assertNull($task->completedAt());
        self::assertFalse($task->isCompleted());
        self::assertSame(0, $task->revision());
        self::assertNull(new Task(self::TASK, self::BOARD, self::TODO, 'T', null, self::at('now'))->createdBy());

        $task->revisionSaved();
        self::assertSame(1, $task->revision());

        self::assertThrown(InvalidTask::class, 'The board identifier', static fn (): Task => new Task(self::TASK, 'b', self::TODO, 'T', null, self::at('now')));
        self::assertThrown(InvalidTask::class, 'The column identifier', static fn (): Task => new Task(self::TASK, self::BOARD, 'c', 'T', null, self::at('now')));
        self::assertThrown(InvalidTask::class, 'A title is 1 to 200 characters', static fn (): Task => new Task(self::TASK, self::BOARD, self::TODO, str_repeat('t', 201), null, self::at('now')));
        self::assertThrown(InvalidTask::class, 'A member is', static fn (): Task => new Task(self::TASK, self::BOARD, self::TODO, 'T', 'a@b', self::at('now')));
    }

    public function testEditingAndScheduling(): void
    {
        $task = $this->task();
        $task->retitle(' Rent the hall ');
        $task->describe(" Call first\r\n");
        $task->schedule(self::at('2026-12-10 12:00:00+01:00'));

        self::assertSame('Rent the hall', $task->title());
        self::assertSame('Call first', $task->description());
        self::assertSame('2026-12-10T11:00:00+00:00', $task->dueAt()?->format(\DATE_ATOM));

        $task->schedule(null);
        self::assertNull($task->dueAt());
        self::assertThrown(InvalidTask::class, 'title', static fn () => $task->retitle(''));
    }

    public function testRepeating(): void
    {
        $task = $this->task();

        self::assertThrown(InvalidTask::class, 'A repeating task has a due date and a rule of 1 to 255 bytes.', static fn () => $task->repeat('FREQ=DAILY', self::at('2026-12-10')));

        $task->schedule(self::at('2026-12-10 12:00:00+01:00'));
        self::assertThrown(InvalidTask::class, 'A repeating task has a due date', static fn () => $task->repeat('FREQ=DAILY', null));
        self::assertThrown(InvalidTask::class, 'A repeating task has a due date', static fn () => $task->repeat('', self::at('2026-12-10')));
        self::assertThrown(InvalidTask::class, 'A repeating task has a due date', static fn () => $task->repeat(str_repeat('F', 256), self::at('2026-12-10')));

        $task->repeat(str_repeat('F', 255), self::at('2026-12-10 12:00:00+01:00'));
        $task->repeat('FREQ=WEEKLY', self::at('2026-12-10 12:00:00+01:00'));

        self::assertTrue($task->repeats());
        self::assertSame('FREQ=WEEKLY', $task->rule());
        self::assertSame('2026-12-10T11:00:00+00:00', $task->repeatFrom()?->format(\DATE_ATOM));
        self::assertThrown(InvalidTask::class, 'A repeating task keeps a due date: stop the repeat first.', static fn () => $task->schedule(null));

        $task->schedule(self::at('2026-12-17 11:00:00 UTC'));
        $task->repeat(null, self::at('2026-12-10'));
        self::assertFalse($task->repeats());
        self::assertNull($task->repeatFrom());
        self::assertSame('2026-12-17T11:00:00+00:00', $task->dueAt()?->format(\DATE_ATOM));
    }

    public function testPlacing(): void
    {
        $task = $this->task();
        $task->place(self::DONE, 3);

        self::assertSame(self::DONE, $task->columnId());
        self::assertSame(3, $task->position());

        $task->place(self::TODO, 0);
        self::assertSame(0, $task->position());
        self::assertThrown(InvalidTask::class, 'A place in a column starts at 0.', static fn () => $task->place(self::TODO, -1));
        self::assertThrown(InvalidTask::class, 'The column identifier', static fn () => $task->place('x', 1));
    }

    public function testAssigningAndFinishing(): void
    {
        $task = $this->task();

        self::assertFalse($task->isFinishedByAll());
        self::assertTrue($task->assign('cat'));
        self::assertTrue($task->assign('ana'));
        self::assertFalse($task->assign('cat'));
        self::assertTrue($task->assign('42'));
        self::assertSame(['42', 'ana', 'cat'], array_map(strval(...), array_keys($task->assignees())));
        self::assertTrue($task->isAssigned('ana'));
        self::assertTrue($task->isAssigned('42'));
        self::assertFalse($task->isAssigned('bob'));
        self::assertFalse($task->isFinishedByAll());

        self::assertTrue($task->finish('ana', self::at('2026-12-07 10:00:00+01:00')));
        self::assertFalse($task->finish('ana', self::at('2026-12-08')));
        self::assertSame('2026-12-07T09:00:00+00:00', $task->assignees()['ana']?->format(\DATE_ATOM));
        self::assertFalse($task->isFinishedByAll());

        $task->finish('cat', self::at('2026-12-07'));
        $task->finish('42', self::at('2026-12-07'));
        self::assertTrue($task->isFinishedByAll());

        self::assertTrue($task->unassign('cat'));
        self::assertFalse($task->unassign('cat'));
        self::assertSame(['42', 'ana'], array_map(strval(...), array_keys($task->assignees())));
        self::assertThrown(InvalidTask::class, 'Only an assignee finishes their share of a task.', static fn (): bool => $task->finish('bob', self::at('now')));
        self::assertThrown(InvalidTask::class, 'A member is', static fn (): bool => $task->assign(''));
    }

    public function testATaskHasTwentyAssigneesAtMost(): void
    {
        $task = $this->task();

        for ($i = 0; $i < 20; ++$i) {
            $task->assign('m'.$i);
        }

        self::assertFalse($task->assign('m3'));
        self::assertThrown(InvalidTask::class, 'A task has at most 20 assignees.', static fn (): bool => $task->assign('m20'));
    }

    public function testCompletingAndReopening(): void
    {
        $task = $this->task();
        $task->assign('ana');
        $task->assign('cat');
        $task->finish('ana', self::at('2026-12-07'));
        $task->complete(self::at('2026-12-07 10:00:00+01:00'));
        $task->complete(self::at('2026-12-09'));

        self::assertTrue($task->isCompleted());
        self::assertSame('2026-12-07T09:00:00+00:00', $task->completedAt()?->format(\DATE_ATOM));

        $task->reopen();
        self::assertFalse($task->isCompleted());
        self::assertNull($task->completedAt());
        self::assertSame(['ana' => null, 'cat' => null], $task->assignees());
    }

    public function testLinking(): void
    {
        $task = $this->task();
        $hall = new Target('room', 'hall-a');
        $task->link(new Link($hall, 'Hall A'));
        $task->link(new Link(new Target('supplier', '7'), 'Tents & co'));
        $task->link(new Link($hall, 'Main hall'));

        self::assertSame(['room:hall-a', 'supplier:7'], array_map(static fn (Link $link): string => $link->target->key(), $task->links()));
        self::assertSame('Main hall', $task->linkTo($hall)?->label);
        self::assertNull($task->linkTo(new Target('room', 'hall-b')));
        self::assertTrue($task->unlink($hall));
        self::assertFalse($task->unlink($hall));
        self::assertSame(['supplier:7'], array_map(static fn (Link $link): string => $link->target->key(), $task->links()));
        self::assertSame([0], array_keys($task->links()));

        for ($i = 1; $i < 20; ++$i) {
            $task->link(new Link(new Target('room', (string) $i), 'R'));
        }

        $task->link(new Link(new Target('room', '3'), 'Again'));
        self::assertCount(20, $task->links());
        self::assertThrown(InvalidTask::class, 'A task is linked to 20 targets at most.', static fn () => $task->link(new Link(new Target('room', '20'), 'R')));
    }

    public function testTheChecklist(): void
    {
        $task = $this->task();
        $task->addItem(' Call ');
        $task->addItem('Sign');
        $task->addItem('Pay');
        $task->checkItem(1, self::at('2026-12-07 10:00:00+01:00'));

        self::assertSame(['Call', 'Sign', 'Pay'], array_map(static fn (ChecklistItem $item): string => $item->label, $task->items()));
        self::assertSame([false, true, false], array_map(static fn (ChecklistItem $item): bool => $item->isDone(), $task->items()));
        self::assertSame('2026-12-07T09:00:00+00:00', $task->items()[1]->doneAt?->format(\DATE_ATOM));

        $task->checkItem(1, null);
        self::assertFalse($task->items()[1]->isDone());

        $task->removeItem(0);
        self::assertSame(['Sign', 'Pay'], array_map(static fn (ChecklistItem $item): string => $item->label, $task->items()));
        self::assertSame([0, 1], array_keys($task->items()));
        self::assertThrown(InvalidTask::class, 'The checklist has no item at place 2.', static fn () => $task->checkItem(2, null));
        self::assertThrown(InvalidTask::class, 'The checklist has no item at place -1.', static fn () => $task->removeItem(-1));

        for ($i = 2; $i < 50; ++$i) {
            $task->addItem('Item '.$i);
        }

        self::assertThrown(InvalidTask::class, 'A checklist has at most 50 items.', static fn () => $task->addItem('One too many'));
        self::assertThrown(InvalidTask::class, 'A checklist item is 1 to 200 characters', static fn (): ChecklistItem => new ChecklistItem(str_repeat('i', 201)));
    }

    public function testForgettingAMember(): void
    {
        $task = $this->task();
        $task->assign('cat');

        self::assertFalse($task->forget('dan'));
        self::assertTrue($task->forget('cat'));
        self::assertSame([], $task->assignees());
        self::assertSame('bob', $task->createdBy());
        self::assertTrue($task->forget('bob'));
        self::assertNull($task->createdBy());
        self::assertFalse($task->forget('bob'));

        $both = $this->task();
        $both->assign('bob');
        self::assertTrue($both->forget('bob'));
        self::assertSame([], $both->assignees());
        self::assertNull($both->createdBy());
    }

    public function testTheNextOccurrence(): void
    {
        $task = $this->task();
        $task->describe('Every week');
        $task->schedule(self::at('2026-12-10 11:00:00 UTC'));
        $task->repeat('FREQ=WEEKLY', self::at('2026-12-03 11:00:00 UTC'));
        $task->assign('cat');
        $task->finish('cat', self::at('2026-12-10'));
        $task->link(new Link(new Target('room', 'hall-a'), 'Hall A'));
        $task->addItem('Sweep');
        $task->checkItem(0, self::at('2026-12-10'));
        $task->place(self::DONE, 4);
        $task->complete(self::at('2026-12-10'));

        $next = $task->next(self::NEXT, self::TODO, self::at('2026-12-17 06:00:00-05:00'), self::at('2026-12-10 12:00:00+01:00'));

        self::assertSame(self::NEXT, $next->id());
        self::assertSame(self::BOARD, $next->boardId());
        self::assertSame(self::TODO, $next->columnId());
        self::assertSame(0, $next->position());
        self::assertSame('Book the hall', $next->title());
        self::assertSame('Every week', $next->description());
        self::assertSame('2026-12-17T11:00:00+00:00', $next->dueAt()?->format(\DATE_ATOM));
        self::assertSame('FREQ=WEEKLY', $next->rule());
        self::assertSame('2026-12-03T11:00:00+00:00', $next->repeatFrom()?->format(\DATE_ATOM));
        self::assertSame(['cat' => null], $next->assignees());
        self::assertSame(['room:hall-a'], array_map(static fn (Link $link): string => $link->target->key(), $next->links()));
        self::assertSame([false], array_map(static fn (ChecklistItem $item): bool => $item->isDone(), $next->items()));
        self::assertSame(['Sweep'], array_map(static fn (ChecklistItem $item): string => $item->label, $next->items()));
        self::assertSame('bob', $next->createdBy());
        self::assertSame('2026-12-10T11:00:00+00:00', $next->createdAt()->format(\DATE_ATOM));
        self::assertFalse($next->isCompleted());
        self::assertSame(0, $next->revision());
    }

    public function testRestoring(): void
    {
        $task = Task::restore(
            self::TASK,
            self::BOARD,
            self::DONE,
            5,
            'Title',
            'Text',
            self::at('2026-12-10 06:00:00-05:00'),
            'FREQ=DAILY',
            self::at('2026-12-01 06:00:00-05:00'),
            [42 => null, 'ana' => self::at('2026-12-07 10:00:00+01:00')],
            [new Link(new Target('room', '1'), 'R', self::at('2026-12-06 10:00:00+01:00'))],
            [new ChecklistItem('Item', self::at('2026-12-05 10:00:00+01:00'))],
            'bob',
            self::at('2026-12-01 10:00:00+01:00'),
            self::at('2026-12-07 11:00:00+01:00'),
            4,
        );

        self::assertSame(self::DONE, $task->columnId());
        self::assertSame(5, $task->position());
        self::assertSame('Text', $task->description());
        self::assertSame('2026-12-10T11:00:00+00:00', $task->dueAt()?->format(\DATE_ATOM));
        self::assertSame('FREQ=DAILY', $task->rule());
        self::assertSame('2026-12-01T11:00:00+00:00', $task->repeatFrom()?->format(\DATE_ATOM));
        self::assertSame(['42', 'ana'], array_map(strval(...), array_keys($task->assignees())));
        self::assertNull($task->assignees()[42]);
        self::assertSame('2026-12-07T09:00:00+00:00', $task->assignees()['ana']?->format(\DATE_ATOM));
        self::assertSame('2026-12-06T09:00:00+00:00', $task->links()[0]->removedAt?->format(\DATE_ATOM));
        self::assertTrue($task->links()[0]->isRemoved());
        self::assertSame('2026-12-05T09:00:00+00:00', $task->items()[0]->doneAt?->format(\DATE_ATOM));
        self::assertSame('2026-12-07T10:00:00+00:00', $task->completedAt()?->format(\DATE_ATOM));
        self::assertSame(4, $task->revision());

        $bare = Task::restore(self::TASK, self::BOARD, self::TODO, 0, 'T', '', null, null, null, [], [], [], null, self::at('now'), null, 0);
        self::assertNull($bare->dueAt());
        self::assertNull($bare->completedAt());
        self::assertFalse(new Link(new Target('room', '1'), 'R')->isRemoved());

        $items = array_fill(0, 51, new ChecklistItem('I'));
        self::assertThrown(InvalidTask::class, 'A checklist has at most 50 items.', static fn (): Task => Task::restore(self::TASK, self::BOARD, self::TODO, 0, 'T', '', null, null, null, [], [], $items, null, self::at('now'), null, 0));
        self::assertThrown(InvalidTask::class, 'A member is', static fn (): Task => Task::restore(self::TASK, self::BOARD, self::TODO, 0, 'T', '', null, null, null, ['a@b' => null], [], [], null, self::at('now'), null, 0));
    }

    public function testATarget(): void
    {
        $target = new Target('room', 'hall-a');

        self::assertSame('room', $target->type);
        self::assertSame('hall-a', $target->id);
        self::assertSame('room:hall-a', $target->key());
        self::assertThrown(InvalidTask::class, 'A target type', static fn (): Target => new Target('Room', '1'));
        self::assertThrown(InvalidTask::class, 'A target identifier', static fn (): Target => new Target('room', ''));
    }
}
