<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Application;

use Phil\TasksBundle\Application\TaskMaintenance;
use Phil\TasksBundle\Domain\Exception\ConcurrentChange;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\Target;
use Phil\TasksBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\TasksBundle\Tests\Unit\Fixture\ProxyRepository;
use Phil\TasksBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskMaintenance::class)]
final class TaskMaintenanceTest extends TestCase
{
    use AssertsThrown;

    public function testATargetRemovedOrRenamed(): void
    {
        $world = new World();
        $board = $world->board();
        $hall = new Target('room', 'hall-a');
        $one = $world->task($board, 'One');
        $two = $world->task($board, 'Two');
        $world->task($board, 'Three');
        $world->details->link('bob', $one->id(), $hall, 'Hall A');
        $world->details->link('bob', $two->id(), $hall, 'Hall A');
        $world->details->link('bob', $two->id(), new Target('room', 'hall-b'), 'Hall B');

        self::assertSame(2, $world->maintenance->targetRelabelled($hall, ' Grand hall '));
        self::assertSame(0, $world->maintenance->targetRelabelled($hall, 'Grand hall'));
        self::assertSame('Grand hall', $world->repository->task($one->id())?->linkTo($hall)?->label);
        self::assertSame('Hall B', $world->repository->task($two->id())?->linkTo(new Target('room', 'hall-b'))?->label);

        $world->clock->sleep(60);
        self::assertSame(2, $world->maintenance->targetRemoved($hall));
        $world->clock->sleep(60);
        self::assertSame(0, $world->maintenance->targetRemoved($hall));

        $link = $world->repository->task($two->id())->linkTo($hall);
        self::assertSame('2026-12-07T09:01:00+00:00', $link?->removedAt?->format(\DATE_ATOM));
        self::assertSame('Grand hall', $link->label);
        self::assertFalse($world->repository->task($two->id())->linkTo(new Target('room', 'hall-b'))->isRemoved());

        self::assertSame(2, $world->maintenance->targetRelabelled($hall, 'Old hall'));
        self::assertSame('2026-12-07T09:01:00+00:00', $world->repository->task($one->id())->linkTo($hall)->removedAt?->format(\DATE_ATOM));
        self::assertThrown(InvalidTask::class, 'label', static fn (): int => $world->maintenance->targetRelabelled($hall, ''));
    }

    public function testTheTargetsAreReadAPageAtATime(): void
    {
        $world = new World();
        $board = $world->board();
        $hall = new Target('room', 'hall-a');

        for ($i = 0; $i < TaskMaintenance::PAGE + 1; ++$i) {
            $world->details->link('bob', $world->task($board, 'T'.$i)->id(), $hall, 'Hall A');
        }

        self::assertSame(201, $world->maintenance->targetRemoved($hall));
    }

    public function testExportingAndForgettingAMember(): void
    {
        $world = new World();
        $board = $world->board();
        $mine = $world->boards->create('ana', 'crew', 'Mine');
        $created = $world->task($board, 'Created by Bob');
        $assigned = $world->tasks->create('cat', $board->id(), 'Assigned to Bob');
        $world->tasks->assign('cat', $assigned->id(), 'bob');
        $world->tasks->create('cat', $board->id(), 'Not Bob');

        $export = $world->maintenance->export('bob');
        self::assertSame([], $export['boards']);
        self::assertSame([$created->id(), $assigned->id()], array_map(static fn (Task $task): string => $task->id(), $export['tasks']));
        self::assertSame([$board->id(), $mine->id()], array_map(static fn (Board $board): string => $board->id(), $world->maintenance->export('ana')['boards']));

        self::assertSame(2, $world->maintenance->forget('bob'));
        self::assertSame(['boards' => [], 'tasks' => []], $world->maintenance->export('bob'));
        self::assertNull($world->repository->task($created->id())?->createdBy());
        self::assertSame([], $world->repository->task($assigned->id())?->assignees());
        self::assertSame('cat', $world->repository->task($assigned->id())->createdBy());

        self::assertSame(2, $world->maintenance->forget('ana'));
        self::assertNull($world->repository->board($board->id())?->createdBy());
        self::assertSame(0, $world->maintenance->forget('ana'));
        self::assertThrown(InvalidTask::class, 'A member is', static fn (): array => $world->maintenance->export(''));
        self::assertThrown(InvalidTask::class, 'A member is', static fn (): int => $world->maintenance->forget(''));
    }

    public function testAMemberIsExportedAndForgottenAPageAtATime(): void
    {
        $world = new World(maxBoards: 1_000);
        $board = $world->board();

        for ($i = 0; $i < TaskMaintenance::PAGE; ++$i) {
            $world->boards->create('ana', 'crew', 'B'.$i);
        }

        for ($i = 0; $i < TaskMaintenance::PAGE + 1; ++$i) {
            $world->tasks->create('ana', $board->id(), 'T'.$i);
        }

        $export = $world->maintenance->export('ana');
        self::assertCount(201, $export['boards']);
        self::assertCount(201, $export['tasks']);
        self::assertSame(402, $world->maintenance->forget('ana'));
    }

    public function testAChangeLostToAnotherIsTriedAgain(): void
    {
        $world = new World();
        $board = $world->board();
        $hall = new Target('room', 'hall-a');
        $task = $world->task($board);
        $world->details->link('bob', $task->id(), $hall, 'Hall A');
        $repository = new ProxyRepository($world->repository);
        $repository->losses = 2;

        self::assertSame(1, new TaskMaintenance($repository, $world->clock)->targetRemoved($hall));
        self::assertTrue($world->repository->task($task->id())?->linkTo($hall)?->isRemoved());
        self::assertSame(0, $repository->losses);

        $world->details->link('bob', $task->id(), $hall, 'Hall A');
        $repository->losses = 3;
        self::assertThrown(ConcurrentChange::class, 'The task', static fn (): int => new TaskMaintenance($repository, $world->clock)->targetRemoved($hall));
        self::assertSame(0, $repository->losses);
        self::assertSame('Hall A', $world->repository->task($task->id())->linkTo($hall)->label);

        $repository->losses = 1;
        self::assertSame(1, new TaskMaintenance($repository, $world->clock)->forget('ana'));
        self::assertNull($world->repository->board($board->id())?->createdBy());
    }

    public function testATaskGoneMeanwhileIsLeftAlone(): void
    {
        $world = new World();
        $board = $world->board();
        $hall = new Target('room', 'hall-a');
        $task = $world->task($board);
        $world->details->link('bob', $task->id(), $hall, 'Hall A');
        $repository = new ProxyRepository($world->repository);
        $repository->vanish = true;

        self::assertSame(0, new TaskMaintenance($repository, $world->clock)->targetRemoved($hall));
    }
}
