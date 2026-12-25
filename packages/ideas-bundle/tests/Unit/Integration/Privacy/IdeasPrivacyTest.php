<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Integration\Privacy;

use DateTimeImmutable;
use Phil\IdeasBundle\Application\IdeasMaintenance;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\Support;
use Phil\IdeasBundle\Integration\Privacy\IdeasPrivacy;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(IdeasPrivacy::class)]
final class IdeasPrivacyTest extends TestCase
{
    public function testTheMemberIsForgottenAndTheReportStaysTheSameOnASecondRun(): void
    {
        $world = new World();
        $theirs = $world->idea('bob');
        $other = $world->idea('ana');
        $world->supports->support('bob', $other->id());
        $eraser = new IdeasPrivacy($world->maintenance);
        $at = $theirs->createdAt()->format(\DATE_ATOM);

        self::assertSame([
            'ideas' => [['board' => $theirs->board(), 'title' => $theirs->title(), 'body' => $theirs->body(), 'status' => 'open', 'created_at' => $at, 'edited_at' => null]],
            'supports' => [['board' => $other->board(), 'idea' => $other->title(), 'active' => true, 'created_at' => '2026-12-03T10:02:00+00:00']],
        ], $eraser->export(DataSubject::fromString('bob')));

        $report = $eraser->erase(DataSubject::fromString('bob'));

        self::assertSame('ideas', $eraser->module()->value);
        self::assertSame('ghost', $world->fresh($theirs)->author());
        self::assertSame(0, $world->fresh($other)->supports());
        self::assertNull($world->repository->support($other->id(), 'bob'));
        self::assertSame([
            'phil_ideas_support' => 'deleted',
            'phil_ideas_idea.author' => 'pseudonymised',
            'phil_ideas_update.author' => 'pseudonymised',
            'phil_ideas_idea.responded_by' => 'pseudonymised',
            'phil_ideas_consultation.opened_by' => 'pseudonymised',
            'phil_ideas_consultation.closed_by' => 'pseudonymised',
        ], array_map(static fn (ErasureEffect $effect): string => $effect->value, $report->effects));
        self::assertSame([], $eraser->export(DataSubject::fromString('bob')));
        self::assertEquals($report, $eraser->erase(DataSubject::fromString('bob')));
    }

    public function testASubjectThatCannotBeAMemberHasNothingHere(): void
    {
        $world = new World();
        $idea = $world->idea('ana');

        $report = new IdeasPrivacy($world->maintenance)->erase(DataSubject::fromString('ana@example.org'));

        self::assertSame('ana', $world->fresh($idea)->author());
        self::assertSame('ideas', $report->module->value);
        self::assertSame([], new IdeasPrivacy($world->maintenance)->export(DataSubject::fromString('ana@example.org')));
    }

    public function testEveryPageIsExported(): void
    {
        $world = new World();
        $at = new DateTimeImmutable('2026-12-03 10:00 UTC');

        for ($i = 0; $i <= IdeasMaintenance::MAX_BATCH; ++$i) {
            $id = \sprintf('01JKA%021d', $i);
            $world->repository->save(new Idea($id, 'product', 'bob', 'The idea '.$i.' of the board', 'Its text.', $at));
            $world->repository->saveSupport(new Support($id, 'product', 'cy', $at, false));
        }

        $export = $world->maintenance->export('bob');
        $supports = $world->maintenance->export('cy')['supports'];

        self::assertCount(IdeasMaintenance::MAX_BATCH + 1, $export['ideas']);
        self::assertCount(IdeasMaintenance::MAX_BATCH + 1, $supports);
        self::assertSame(['board' => 'product', 'idea' => 'The idea 0 of the board', 'active' => false, 'created_at' => '2026-12-03T10:00:00+00:00'], $supports[0]);
    }

    public function testASupportWhoseIdeaIsGoneIsExportedWithoutItsTitle(): void
    {
        $world = new World();
        $world->repository->saveSupport(new Support('01JKA00000000000000000000A', 'product', 'cy', new DateTimeImmutable('2026-12-03 10:00 UTC'), true));

        self::assertNull($world->maintenance->export('cy')['supports'][0]['idea']);
    }
}
