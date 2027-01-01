<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Integration\Privacy;

use DateTimeImmutable;
use Phil\IdeasBundle\Application\IdeasMaintenance;
use Phil\IdeasBundle\Domain\Enum\ConsultationBallot;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\IdeaUpdate;
use Phil\IdeasBundle\Domain\Model\Support;
use Phil\IdeasBundle\Domain\ValueObject\ConsultationResult;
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
            'ideas' => [['id' => $theirs->id(), 'board' => $theirs->board(), 'title' => $theirs->title(), 'body' => $theirs->body(), 'status' => 'open', 'created_at' => $at, 'edited_at' => null]],
            'supports' => [['board' => $other->board(), 'idea_id' => $other->id(), 'idea' => $other->title(), 'active' => true, 'created_at' => '2026-12-03T10:02:00+00:00']],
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

    public function testWhatAModeratorWroteIsExported(): void
    {
        $world = new World();
        $one = $world->idea();
        $other = $world->idea();
        $world->statuses->change('mod', $one->id(), IdeaStatus::Planned);
        $world->clock->modify('+1 minute');
        $world->statuses->respond('mod', $other->id(), 'We are measuring it.');

        $opened = $world->consultations->open('mod', 'product', 'Which first?', [$one->id(), $other->id()], closesAt: new DateTimeImmutable('2026-12-10 10:00 UTC'));
        $at = new DateTimeImmutable('2026-12-03 10:00 UTC');
        $world->repository->saveConsultation(new Consultation('01JKC00000000000000000000A', 'product', 'poll-9', 'And then?', [$one->id(), $other->id()], ConsultationBallot::Single, 'lead', $at));
        $world->repository->closeConsultation('01JKC00000000000000000000A', new ConsultationResult(0, []), 'mod', $at->modify('+1 day'));

        $export = new IdeasPrivacy($world->maintenance)->export(DataSubject::fromString('mod'));

        self::assertSame(['updates', 'consultations'], array_keys($export));
        $updates = $world->repository->updatesBy('mod', 10);
        self::assertSame([
            ['id' => $updates[0]->id(), 'idea_id' => $updates[0]->ideaId(), 'idea' => $one->title(), 'from' => 'open', 'to' => 'planned', 'text' => null, 'created_at' => '2026-12-03T10:02:00+00:00'],
            ['id' => $updates[1]->id(), 'idea_id' => $other->id(), 'idea' => $other->title(), 'from' => null, 'to' => null, 'text' => 'We are measuring it.', 'created_at' => '2026-12-03T10:03:00+00:00'],
        ], $export['updates']);
        self::assertSame([
            ['id' => '01JKC00000000000000000000A', 'board' => 'product', 'question' => 'And then?', 'opened' => false, 'closed' => true, 'opened_at' => '2026-12-03T10:00:00+00:00', 'closes_at' => null, 'closed_at' => '2026-12-04T10:00:00+00:00'],
            ['id' => $opened->id(), 'board' => 'product', 'question' => 'Which first?', 'opened' => true, 'closed' => false, 'opened_at' => '2026-12-03T10:03:00+00:00', 'closes_at' => '2026-12-10T10:00:00+00:00', 'closed_at' => null],
        ], $export['consultations']);
    }

    public function testTwoIdeasOfTheSameTitleAreToldApart(): void
    {
        $world = new World();
        $ids = [$world->idea('bob')->id(), $world->idea('bob')->id()];

        self::assertSame($ids, array_column($world->maintenance->export('bob')['ideas'], 'id'));
    }

    public function testEveryPageIsExported(): void
    {
        $world = new World();
        $at = new DateTimeImmutable('2026-12-03 10:00 UTC');

        for ($i = 0; $i <= IdeasMaintenance::MAX_BATCH; ++$i) {
            $id = \sprintf('01JKA%021d', $i);
            $world->repository->save(new Idea($id, 'product', 'bob', 'The idea '.$i.' of the board', 'Its text.', $at));
            $world->repository->saveSupport(new Support($id, 'product', 'cy', $at, false));
            $world->repository->saveUpdate(new IdeaUpdate($id, $id, 'mod', null, null, 'Answer '.$i, $at));
            $world->repository->saveConsultation(new Consultation($id, 'product', 'poll-'.$i, 'Which first?', ['01JKA00000000000000000000A', '01JKA00000000000000000000B'], ConsultationBallot::Single, 'mod', $at));
        }

        $export = $world->maintenance->export('bob');
        $supports = $world->maintenance->export('cy')['supports'];
        $moderated = $world->maintenance->export('mod');

        self::assertCount(IdeasMaintenance::MAX_BATCH + 1, $export['ideas']);
        self::assertCount(IdeasMaintenance::MAX_BATCH + 1, $supports);
        self::assertCount(IdeasMaintenance::MAX_BATCH + 1, array_column($moderated['updates'], null, 'id'));
        self::assertCount(IdeasMaintenance::MAX_BATCH + 1, array_column($moderated['consultations'], null, 'id'));
        self::assertSame(['board' => 'product', 'idea_id' => '01JKA000000000000000000000', 'idea' => 'The idea 0 of the board', 'active' => false, 'created_at' => '2026-12-03T10:00:00+00:00'], $supports[0]);
    }

    public function testASupportWhoseIdeaIsGoneIsExportedWithoutItsTitle(): void
    {
        $world = new World();
        $world->repository->saveSupport(new Support('01JKA00000000000000000000A', 'product', 'cy', new DateTimeImmutable('2026-12-03 10:00 UTC'), true));

        $support = $world->maintenance->export('cy')['supports'][0];
        self::assertSame(['01JKA00000000000000000000A', null], [$support['idea_id'], $support['idea']]);
    }
}
