<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Application;

use Phil\TasksBundle\Application\Access;
use Phil\TasksBundle\Application\TaskDetails;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Exception\TaskNotFound;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\ChecklistItem;
use Phil\TasksBundle\Domain\ValueObject\Link;
use Phil\TasksBundle\Domain\ValueObject\Target;
use Phil\TasksBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\TasksBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskDetails::class)]
#[CoversClass(Access::class)]
final class TaskDetailsTest extends TestCase
{
    use AssertsThrown;

    public function testLinkingATaskToTargets(): void
    {
        $world = new World();
        $task = $world->task($world->board());
        $hall = new Target('room', 'hall-a');

        $linked = $world->details->link('cat', $task->id(), $hall, 'Hall A');
        self::assertSame('Hall A', $linked->linkTo($hall)?->label);

        $world->details->link('cat', $task->id(), new Target('supplier', '7'), 'Tents & co');
        $world->details->link('cat', $task->id(), $hall, 'Main hall');

        $kept = $world->repository->task($task->id());
        self::assertSame(['room:hall-a', 'supplier:7'], array_map(static fn (Link $link): string => $link->target->key(), $kept?->links() ?? []));
        self::assertSame('Main hall', $kept?->linkTo($hall)?->label);

        self::assertSame(['supplier:7'], array_map(static fn (Link $link): string => $link->target->key(), $world->details->unlink('cat', $task->id(), $hall)->links()));
        self::assertNull($world->repository->task($task->id())?->linkTo($hall));
        self::assertSame(4, $world->repository->task($task->id())?->revision());
        self::assertThrown(TaskNotFound::class, null, static fn (): Task => $world->details->link('dan', $task->id(), $hall, 'Hall A'));
        self::assertThrown(InvalidTask::class, 'label', static fn (): Task => $world->details->link('cat', $task->id(), $hall, ''));
    }

    public function testTheTypesLinkedTo(): void
    {
        $world = new World(targetTypes: ['room', 'supplier']);
        $task = $world->task($world->board());

        self::assertCount(1, $world->details->link('cat', $task->id(), new Target('supplier', '7'), 'Tents')->links());
        self::assertThrown(InvalidTask::class, 'Tasks are not linked to targets of the type "session".', static fn (): Task => $world->details->link('cat', $task->id(), new Target('session', '1'), 'Talk'));
        self::assertThrown(InvalidTask::class, 'A target type', static fn (): World => new World(targetTypes: ['Room']));
    }

    public function testTheChecklist(): void
    {
        $world = new World();
        $task = $world->task($world->board());

        $world->details->addItem('cat', $task->id(), 'Call');
        $world->details->addItem('cat', $task->id(), 'Sign');
        $world->clock->sleep(60);

        $checked = $world->details->checkItem('cat', $task->id(), 1);

        self::assertSame('2026-12-07T09:01:00+00:00', $checked->items()[1]->doneAt?->format(\DATE_ATOM));
        self::assertSame([false, true], array_map(static fn (ChecklistItem $item): bool => $item->isDone(), $world->repository->task($task->id())?->items() ?? []));

        $world->details->uncheckItem('cat', $task->id(), 1);
        self::assertFalse($world->repository->task($task->id())?->items()[1]->isDone());

        self::assertSame(['Sign'], array_map(static fn (ChecklistItem $item): string => $item->label, $world->details->removeItem('cat', $task->id(), 0)->items()));
        self::assertSame(['Sign'], array_map(static fn (ChecklistItem $item): string => $item->label, $world->repository->task($task->id())->items()));
        self::assertThrown(InvalidTask::class, 'The checklist has no item at place 3.', static fn (): Task => $world->details->checkItem('cat', $task->id(), 3));
        self::assertThrown(TaskNotFound::class, null, static fn (): Task => $world->details->addItem('dan', $task->id(), 'Mine'));
    }
}
