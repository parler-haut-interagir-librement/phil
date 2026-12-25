<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\TasksBundle\Application\TaskMaintenance;
use Phil\TasksBundle\Domain\Exception\ConcurrentChange;
use Phil\TasksBundle\Infrastructure\Privacy\TasksPrivacy;
use Phil\TasksBundle\Tests\Unit\Fixture\ProxyRepository;
use Phil\TasksBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TasksPrivacy::class)]
final class TasksPrivacyTest extends TestCase
{
    public function testAMemberIsExportedWithoutTheOthersThenErasedAndTheReportStaysTheSame(): void
    {
        $world = new World();
        $board = $world->board();
        $hall = $world->tasks->create('ana', $board->id(), 'Book the hall', null, 'Before Friday.', new DateTimeImmutable('2026-12-11 17:00 UTC'));
        $signs = $world->task($board, 'Print the signs');
        $world->tasks->assign('ana', $signs->id(), 'cat');
        $world->tasks->assign('ana', $signs->id(), '42');
        $world->tasks->finish('42', $signs->id());

        $privacy = new TasksPrivacy($world->maintenance);
        $ana = DataSubject::fromString('ana');
        $numeric = DataSubject::fromString('42');

        self::assertSame('tasks', $privacy->module()->value);
        self::assertSame([
            'boards' => [['team' => 'crew', 'name' => 'Convention', 'created_at' => '2026-12-07T09:00:00+00:00']],
            'tasks' => [[
                'title' => 'Book the hall',
                'description' => 'Before Friday.',
                'due_at' => '2026-12-11T17:00:00+00:00',
                'created_by_you' => true,
                'assigned_to_you' => false,
                'finished_at' => null,
                'created_at' => '2026-12-07T09:00:00+00:00',
            ]],
        ], $privacy->export($ana));
        self::assertSame(['tasks' => [[
            'title' => 'Print the signs',
            'description' => '',
            'due_at' => null,
            'created_by_you' => false,
            'assigned_to_you' => true,
            'finished_at' => '2026-12-07T09:00:00+00:00',
            'created_at' => '2026-12-07T09:00:00+00:00',
        ]]], $privacy->export($numeric));

        $report = $privacy->erase($ana);
        $privacy->erase($numeric);

        self::assertSame([
            'phil_tasks_boards.created_by' => ErasureEffect::Redacted,
            'phil_tasks_tasks.created_by' => ErasureEffect::Redacted,
            'phil_tasks_assignees' => ErasureEffect::Deleted,
        ], $report->effects);
        self::assertSame([], $privacy->export($ana));
        self::assertSame([], $privacy->export($numeric));
        self::assertNull($world->repository->task($hall->id())?->createdBy());
        self::assertSame(['cat'], array_keys($world->repository->task($signs->id())?->assignees() ?? []));
        self::assertEquals($report, $privacy->erase($ana));
    }

    public function testAnErasureThatLosesToOtherWritesIsNotReported(): void
    {
        $world = new World();
        $world->board();

        $repository = new ProxyRepository($world->repository);
        $repository->losses = 3;

        $this->expectException(ConcurrentChange::class);

        new TasksPrivacy(new TaskMaintenance($repository, $world->clock))->erase(DataSubject::fromString('ana'));
    }

    public function testASubjectThatCannotBeAMemberHasNothingHere(): void
    {
        $privacy = new TasksPrivacy(new World()->maintenance);
        $address = DataSubject::fromString('ana@example.org');

        self::assertSame([], $privacy->export($address));
        self::assertSame('tasks', $privacy->erase($address)->module->value);
    }
}
