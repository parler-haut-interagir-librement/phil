<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\IdeasBundle\Application\Consultations;
use Phil\IdeasBundle\Application\IdeaBox;
use Phil\IdeasBundle\Domain\Enum\ConsultationBallot;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Event\ConsultationClosed;
use Phil\IdeasBundle\Domain\Event\ConsultationOpened;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Exception\ConsultationNotFound;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\ValueObject\ConsultationResult;
use Phil\IdeasBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Consultations::class)]
#[CoversClass(IdeaBox::class)]
final class ConsultationsTest extends TestCase
{
    use AssertsThrown;

    public function testAModeratorOpensAConsultation(): void
    {
        $world = new World();
        $first = $world->idea(title: 'A dark theme for the editor');
        $second = $world->idea('bob', title: 'Keyboard shortcuts everywhere');
        $closesAt = $world->clock->now()->modify('+7 days');
        $world->events->clear();

        $consultation = $world->consultations->open('lead', 'product', ' Which first? ', [$second->id(), $first->id(), $second->id()], ConsultationBallot::Ranked, $closesAt);

        self::assertSame('poll-1', $consultation->pollId());
        self::assertSame('Which first?', $world->freshConsultation($consultation)->question());
        self::assertSame([$second->id(), $first->id()], $world->freshConsultation($consultation)->ideaIds());
        self::assertSame(ConsultationBallot::Ranked, $world->freshConsultation($consultation)->ballot());
        self::assertSame('lead', $world->freshConsultation($consultation)->openedBy());
        self::assertEquals($world->clock->now(), $world->freshConsultation($consultation)->openedAt());
        self::assertEquals($closesAt, $world->freshConsultation($consultation)->closesAt());
        self::assertTrue($world->freshConsultation($consultation)->isOpen());
        self::assertSame(
            ['consultation' => $consultation->id(), 'openedBy' => 'lead', 'question' => 'Which first?', 'ideas' => [$second->id() => 'Keyboard shortcuts everywhere', $first->id() => 'A dark theme for the editor'], 'ballot' => ConsultationBallot::Ranked, 'closesAt' => $closesAt],
            $world->polls->opened['poll-1'],
        );
        self::assertEquals([new ConsultationOpened($consultation->id(), 'product')], $world->events->all());
        self::assertSame($consultation->id(), $world->consultations->of($first->id())?->id());
        self::assertNull($world->consultations->of($world->idea()->id()));
        self::assertSame(ConsultationBallot::Single, $world->consultations->open('mod', 'product', 'Again?', [$first->id(), $second->id()])->ballot());
    }

    public function testWhatAConsultationOffers(): void
    {
        $world = new World();
        $first = $world->idea();
        $second = $world->idea('bob');
        $elsewhere = $world->idea('bob', 'other');
        $done = $world->idea('cy');
        $world->statuses->change('mod', $done->id(), IdeaStatus::Done);
        $merged = $world->idea('dee');
        $world->merges->merge('mod', $merged->id(), $first->id());
        $past = $world->clock->now();

        self::assertThrown(ActionNotAllowed::class, 'Only a moderator opens a consultation.', static fn (): Consultation => $world->consultations->open('ana', 'product', 'Which?', [$first->id(), $second->id()]));
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator opens a consultation.', static fn (): Consultation => $world->consultations->open('lead', 'other', 'Which?', [$first->id(), $second->id()]));
        self::assertThrown(ActionNotAllowed::class, 'A consultation offers ideas of its own board.', static fn (): Consultation => $world->consultations->open('mod', 'product', 'Which?', [$first->id(), $elsewhere->id()]));
        self::assertThrown(ActionNotAllowed::class, 'A done idea is not offered to a consultation.', static fn (): Consultation => $world->consultations->open('mod', 'product', 'Which?', [$first->id(), $done->id()]));
        self::assertThrown(ActionNotAllowed::class, 'The idea was merged into another.', static fn (): Consultation => $world->consultations->open('mod', 'product', 'Which?', [$first->id(), $merged->id()]));
        self::assertThrown(InvalidIdea::class, 'A consultation offers 2 to 20 different ideas.', static fn (): Consultation => $world->consultations->open('mod', 'product', 'Which?', [$first->id(), $first->id()]));
        self::assertThrown(InvalidIdea::class, 'A question is 1 to 200 characters', static fn (): Consultation => $world->consultations->open('mod', 'product', ' ', [$first->id(), $second->id()]));
        self::assertThrown(InvalidIdea::class, 'A consultation closes after it opens.', static fn (): Consultation => $world->consultations->open('mod', 'product', 'Which?', [$first->id(), $second->id()], ConsultationBallot::Single, $past));
        self::assertSame([], $world->polls->opened);
    }

    public function testAModeratorClosesItOnce(): void
    {
        $world = new World();
        $first = $world->idea();
        $second = $world->idea('bob');
        $consultation = $world->consultations->open('lead', 'product', 'Which first?', [$first->id(), $second->id()]);
        $world->polls->scores = [$second->id() => 3, $first->id() => 1];
        $world->polls->ballots = 4;
        $world->clock->modify('+1 day');
        $world->events->clear();

        $closed = $world->consultations->close('mod', $consultation->id());

        self::assertFalse($closed->isOpen());
        self::assertSame('mod', $closed->closedBy());
        self::assertEquals($world->clock->now(), $closed->closedAt());
        self::assertSame([$second->id()], $closed->result()?->winners());
        self::assertSame(4, $closed->result()->ballots);
        self::assertSame([['poll-1', 'lead']], $world->polls->closings);
        self::assertEquals([new ConsultationClosed($consultation->id(), 'product')], $world->events->all());

        $world->polls->scores = [$first->id() => 9];
        $again = $world->consultations->close('lead', $consultation->id());

        self::assertSame([$second->id()], $again->result()?->winners());
        self::assertSame('mod', $again->closedBy());
        self::assertCount(1, $world->polls->closings);
        self::assertSame(['ConsultationClosed'], $world->eventNames());
        self::assertNull($world->consultations->of($first->id()));
        $world->ideas->delete('ana', $first->id());
    }

    public function testOnlyAModeratorCloses(): void
    {
        $world = new World();
        $consultation = $world->consultations->open('mod', 'product', 'Which first?', [$world->idea()->id(), $world->idea()->id()]);

        self::assertThrown(ActionNotAllowed::class, 'Only a moderator closes a consultation.', static fn (): Consultation => $world->consultations->close('ana', $consultation->id()));
        self::assertThrown(ConsultationNotFound::class, 'No consultation "01JKC00000000000000000000A".', static fn (): Consultation => $world->consultations->close('mod', '01JKC00000000000000000000A'));
        self::assertThrown(InvalidIdea::class, 'The consultation identifier', static fn (): Consultation => $world->consultations->get('nope'));
        self::assertSame([], $world->polls->closings);
    }

    public function testTheLoserOfTwoClosingsReadsTheResult(): void
    {
        $world = new World();
        $first = $world->idea();
        $second = $world->idea('bob');
        $consultation = $world->consultations->open('mod', 'product', 'Which first?', [$first->id(), $second->id()]);
        $world->polls->scores = [$second->id() => 5];
        $world->polls->ballots = 5;
        $world->polls->meanwhile = static fn (): bool => $world->repository->closeConsultation($consultation->id(), new ConsultationResult(2, [$first->id() => ['score' => 2, 'place' => 1]]), 'lead', $world->clock->now());
        $world->events->clear();

        $read = $world->consultations->close('mod', $consultation->id());

        self::assertSame([$first->id()], $read->result()?->winners());
        self::assertSame('lead', $read->closedBy());
        self::assertSame([], $world->events->all());

        $world->polls->meanwhile = null;
        self::assertSame(0, $world->consultations->closeDue());
    }

    public function testTheLoserOfTwoDueClosingsCountsNothing(): void
    {
        $world = new World();
        $consultation = $world->consultations->open('mod', 'product', 'Which first?', [$world->idea()->id(), $world->idea()->id()], ConsultationBallot::Single, $world->clock->now()->modify('+1 minute'));
        $world->polls->meanwhile = static fn (): bool => $world->repository->closeConsultation($consultation->id(), new ConsultationResult(0, []), 'lead', $world->clock->now());
        $world->clock->modify('+1 hour');
        $world->events->clear();

        self::assertSame(0, $world->consultations->closeDue());
        self::assertSame([], $world->events->all());
        self::assertSame('lead', $world->freshConsultation($consultation)->closedBy());
    }

    public function testTheDueConsultationsAreClosed(): void
    {
        $world = new World();
        $ideas = [$world->idea()->id(), $world->idea()->id()];
        $soon = $world->consultations->open('mod', 'product', 'Soon?', $ideas, ConsultationBallot::Single, $world->clock->now()->modify('+1 hour'));
        $sooner = $world->consultations->open('lead', 'product', 'Sooner?', $ideas, ConsultationBallot::Single, $world->clock->now()->modify('+30 minutes'));
        $later = $world->consultations->open('mod', 'product', 'Later?', $ideas, ConsultationBallot::Single, $world->clock->now()->modify('+2 days'));
        $never = $world->consultations->open('mod', 'product', 'Never?', $ideas);
        $world->clock->modify('+1 hour');
        $world->events->clear();

        self::assertSame(1, $world->consultations->closeDue(1));
        self::assertFalse($world->freshConsultation($sooner)->isOpen());
        self::assertNull($world->freshConsultation($sooner)->closedBy());
        self::assertSame(1, $world->consultations->closeDue());
        self::assertSame(0, $world->consultations->closeDue());
        self::assertFalse($world->freshConsultation($soon)->isOpen());
        self::assertTrue($world->freshConsultation($later)->isOpen());
        self::assertTrue($world->freshConsultation($never)->isOpen());
        self::assertSame([['poll-2', 'lead'], ['poll-1', 'mod']], $world->polls->closings);
        self::assertSame(['ConsultationClosed', 'ConsultationClosed'], $world->eventNames());
        self::assertThrown(InvalidIdea::class, 'A batch closes 1 to 100 consultations.', static fn (): int => $world->consultations->closeDue(0));
        self::assertThrown(InvalidIdea::class, 'A batch closes 1 to 100 consultations.', static fn (): int => $world->consultations->closeDue(101));
        self::assertSame(0, $world->consultations->closeDue(100));
    }

    public function testAClosingInstantMustComeAfterNow(): void
    {
        $world = new World();
        $ideas = [$world->idea()->id(), $world->idea()->id()];

        self::assertThrown(InvalidIdea::class, 'A consultation closes after it opens.', static fn (): Consultation => $world->consultations->open('mod', 'product', 'Now?', $ideas, ConsultationBallot::Single, $world->clock->now()));
        self::assertInstanceOf(DateTimeImmutable::class, $world->consultations->open('mod', 'product', 'Soon?', $ideas, ConsultationBallot::Single, $world->clock->now()->modify('+1 second'))->closesAt());
    }
}
