<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Domain;

use Phil\TasksBundle\Domain\Event\AssigneeFinished;
use Phil\TasksBundle\Domain\Event\BoardCreated;
use Phil\TasksBundle\Domain\Event\TaskAssigned;
use Phil\TasksBundle\Domain\Event\TaskCompleted;
use Phil\TasksBundle\Domain\Event\TaskCreated;
use Phil\TasksBundle\Domain\Event\TaskMoved;
use Phil\TasksBundle\Domain\Event\TaskRecurred;
use Phil\TasksBundle\Domain\Event\TaskRemoved;
use Phil\TasksBundle\Domain\Event\TaskReopened;
use Phil\TasksBundle\Domain\Event\TaskUnassigned;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BoardCreated::class)]
#[CoversClass(TaskCreated::class)]
#[CoversClass(TaskMoved::class)]
#[CoversClass(TaskAssigned::class)]
#[CoversClass(TaskUnassigned::class)]
#[CoversClass(AssigneeFinished::class)]
#[CoversClass(TaskCompleted::class)]
#[CoversClass(TaskReopened::class)]
#[CoversClass(TaskRecurred::class)]
#[CoversClass(TaskRemoved::class)]
final class EventsTest extends TestCase
{
    public function testTheEventsCarryIdentifiersOnly(): void
    {
        self::assertSame(['boardId' => 'b', 'team' => 't', 'member' => 'm'], get_object_vars(new BoardCreated('b', 't', 'm')));
        self::assertSame(['taskId' => 'a', 'boardId' => 'b', 'member' => 'm'], get_object_vars(new TaskCreated('a', 'b', 'm')));
        self::assertSame(['taskId' => 'a', 'boardId' => 'b', 'fromColumnId' => 'f', 'toColumnId' => 't', 'member' => 'm'], get_object_vars(new TaskMoved('a', 'b', 'f', 't', 'm')));
        self::assertSame(['taskId' => 'a', 'boardId' => 'b', 'assignee' => 'c', 'member' => 'm'], get_object_vars(new TaskAssigned('a', 'b', 'c', 'm')));
        self::assertSame(['taskId' => 'a', 'boardId' => 'b', 'assignee' => 'c', 'member' => 'm'], get_object_vars(new TaskUnassigned('a', 'b', 'c', 'm')));
        self::assertSame(['taskId' => 'a', 'boardId' => 'b', 'assignee' => 'c'], get_object_vars(new AssigneeFinished('a', 'b', 'c')));
        self::assertSame(['taskId' => 'a', 'boardId' => 'b', 'member' => 'm'], get_object_vars(new TaskCompleted('a', 'b', 'm')));
        self::assertSame(['taskId' => 'a', 'boardId' => 'b', 'member' => 'm'], get_object_vars(new TaskReopened('a', 'b', 'm')));
        self::assertSame(['taskId' => 'a', 'nextTaskId' => 'n', 'boardId' => 'b'], get_object_vars(new TaskRecurred('a', 'n', 'b')));
        self::assertSame(['taskId' => 'a', 'boardId' => 'b', 'member' => 'm'], get_object_vars(new TaskRemoved('a', 'b', 'm')));
    }
}
