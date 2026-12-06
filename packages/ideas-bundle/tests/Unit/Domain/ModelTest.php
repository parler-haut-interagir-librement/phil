<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\IdeasBundle\Domain\Enum\ConsultationBallot;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\IdeaUpdate;
use Phil\IdeasBundle\Domain\Model\Support;
use Phil\IdeasBundle\Domain\ValueObject\ConsultationResult;
use Phil\IdeasBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Idea::class)]
#[CoversClass(Support::class)]
#[CoversClass(IdeaUpdate::class)]
#[CoversClass(Consultation::class)]
#[CoversClass(ConsultationResult::class)]
final class ModelTest extends TestCase
{
    use AssertsThrown;

    private const string I1 = '01JKA00000000000000000000A';

    private const string I2 = '01JKA00000000000000000000B';

    public function testANewIdea(): void
    {
        $idea = $this->idea();

        self::assertSame([self::I1, 'product', 'ana', 'A dark theme please', 'Its text.'], [$idea->id(), $idea->board(), $idea->author(), $idea->title(), $idea->body()]);
        self::assertSame(IdeaStatus::Open, $idea->status());
        self::assertSame(0, $idea->supports());
        self::assertEquals(self::at('10:00'), $idea->createdAt());
        self::assertEquals(self::at('10:00'), $idea->lastActivityAt());
        self::assertEquals(self::at('10:00'), $idea->keyRefreshedAt());
        self::assertEquals(self::at('10:00'), $idea->keyRefreshUntil());
        self::assertNull($idea->editedAt());
        self::assertNull($idea->response());
        self::assertNull($idea->respondedBy());
        self::assertNull($idea->respondedAt());
        self::assertNull($idea->thresholdReachedAt());
        self::assertNull($idea->mergedInto());
        self::assertSame(0.0, $idea->hotKey());
        self::assertFalse($idea->isAwaitingResponse());
        self::assertEquals([self::I1, 0, 0, self::at('10:00'), self::at('10:00')], [$idea->entry()->id, $idea->entry()->upvotes, $idea->entry()->downvotes, $idea->entry()->publishedAt, $idea->entry()->lastActivityAt]);
    }

    public function testAnIdeaChecksWhatItIsGiven(): void
    {
        self::assertThrown(InvalidIdea::class, 'idea identifier', static fn (): Idea => new Idea('x', 'product', 'ana', 'A dark theme please', 'Text.', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'A board key', static fn (): Idea => new Idea(self::I1, '', 'ana', 'A dark theme please', 'Text.', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'A member', static fn (): Idea => new Idea(self::I1, 'product', '', 'A dark theme please', 'Text.', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'An idea title', static fn (): Idea => new Idea(self::I1, 'product', 'ana', 'Short', 'Text.', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'The text of an idea', static fn (): Idea => new Idea(self::I1, 'product', 'ana', 'A dark theme please', '', self::at('10:00')));

        $idea = $this->idea();
        self::assertThrown(InvalidIdea::class, 'An idea title', static fn () => $idea->revise('Short', 'Text.', self::at('11:00')));
        self::assertThrown(InvalidIdea::class, 'The text of an idea', static fn () => $idea->revise('A dark theme please', ' ', self::at('11:00')));
        self::assertThrown(InvalidIdea::class, 'A response', static fn () => $idea->respond('', 'mod', self::at('11:00')));
        self::assertThrown(InvalidIdea::class, 'A member', static fn () => $idea->respond('Text.', '', self::at('11:00')));
        self::assertThrown(InvalidIdea::class, 'idea identifier', static fn () => $idea->mergeInto('x', self::at('11:00')));
    }

    public function testAnIdeaIsRevisedAndAnswered(): void
    {
        $idea = $this->idea();
        $idea->revise(' A darker theme please ', ' Darker. ', self::at('11:00'));
        $idea->respond(' Seen. ', 'mod', self::at('12:00'));

        self::assertSame(['A darker theme please', 'Darker.', 'Seen.', 'mod'], [$idea->title(), $idea->body(), $idea->response(), $idea->respondedBy()]);
        self::assertEquals(self::at('11:00'), $idea->editedAt());
        self::assertEquals(self::at('12:00'), $idea->respondedAt());
        self::assertEquals(self::at('12:00'), $idea->lastActivityAt());
    }

    public function testTheLatestActivityNeverGoesBack(): void
    {
        $idea = $this->idea();
        $idea->touch(self::at('12:00'));
        $idea->touch(self::at('11:00'));
        $idea->touch(self::at('12:00'));

        self::assertEquals(self::at('12:00'), $idea->lastActivityAt());
    }

    public function testTheStatusesOfAnIdea(): void
    {
        $idea = $this->idea();
        $idea->moveTo(IdeaStatus::Planned, self::at('11:00'));

        self::assertSame(IdeaStatus::Planned, $idea->status());
        self::assertEquals(self::at('11:00'), $idea->lastActivityAt());
        self::assertThrown(ActionNotAllowed::class, 'The idea is already planned.', static fn () => $idea->moveTo(IdeaStatus::Planned, self::at('12:00')));
        self::assertThrown(ActionNotAllowed::class, 'Only a merge gives an idea the merged status.', static fn () => $idea->moveTo(IdeaStatus::Merged, self::at('12:00')));

        $idea->mergeInto(self::I2, self::at('13:00'));
        self::assertThrown(ActionNotAllowed::class, 'A merged idea keeps its status.', static fn () => $idea->moveTo(IdeaStatus::Open, self::at('14:00')));
    }

    public function testCountsAndThreshold(): void
    {
        $idea = $this->idea();
        $idea->countSupports(-3);
        self::assertSame(0, $idea->supports());

        $idea->countSupports(2);
        self::assertFalse($idea->reachThreshold(3, self::at('11:00')));
        self::assertTrue($idea->reachThreshold(2, self::at('11:00')));
        self::assertTrue($idea->isAwaitingResponse());
        self::assertFalse($idea->reachThreshold(1, self::at('12:00')));
        self::assertEquals(self::at('11:00'), $idea->thresholdReachedAt());

        $idea->respond('Seen.', 'mod', self::at('13:00'));
        self::assertFalse($idea->isAwaitingResponse());
    }

    public function testAMergeLeavesAPointer(): void
    {
        $idea = $this->idea();
        $idea->countSupports(4);
        $idea->rekey(2.5, self::at('10:30'), self::at('20:00'));
        $idea->mergeInto(self::I2, self::at('11:00'));

        self::assertSame(self::I2, $idea->mergedInto());
        self::assertSame(IdeaStatus::Merged, $idea->status());
        self::assertSame(0, $idea->supports());
        self::assertSame(0.0, $idea->hotKey());
        self::assertEquals(self::at('10:30'), $idea->keyRefreshUntil());
        self::assertEquals(self::at('11:00'), $idea->lastActivityAt());
    }

    public function testAnIdeaForgetsAMember(): void
    {
        $idea = $this->idea();
        self::assertSame(0, $idea->forget('mod', 'ghost'));
        $idea->respond('Mine.', 'ana', self::at('11:00'));

        self::assertSame(2, $idea->forget('ana', 'ghost'));
        self::assertSame(['ghost', 'ghost'], [$idea->author(), $idea->respondedBy()]);
        self::assertThrown(InvalidIdea::class, 'A member', static fn (): int => $idea->forget('ghost', ''));
    }

    public function testASupport(): void
    {
        $support = new Support(self::I1, 'product', 'bob', self::at('10:00'));

        self::assertSame([self::I1, 'product', 'bob', true], [$support->ideaId(), $support->board(), $support->member(), $support->isActive()]);
        self::assertEquals(self::at('10:00'), $support->createdAt());
        $support->activate(false);
        self::assertFalse($support->isActive());
        self::assertFalse(new Support(self::I1, 'product', 'bob', self::at('10:00'), false)->isActive());
        self::assertThrown(InvalidIdea::class, 'idea identifier', static fn (): Support => new Support('x', 'product', 'bob', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'A board key', static fn (): Support => new Support(self::I1, '', 'bob', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'A member', static fn (): Support => new Support(self::I1, 'product', '', self::at('10:00')));
    }

    public function testAnUpdate(): void
    {
        $change = new IdeaUpdate('01JKE00000000000000000000A', self::I1, 'mod', IdeaStatus::Open, IdeaStatus::Declined, ' No. ', self::at('10:00'));

        self::assertSame(['01JKE00000000000000000000A', self::I1, 'mod', IdeaStatus::Open, IdeaStatus::Declined, 'No.'], [$change->id(), $change->ideaId(), $change->author(), $change->from(), $change->to(), $change->text()]);
        self::assertEquals(self::at('10:00'), $change->createdAt());
        self::assertSame(0, $change->forget('ana', 'ghost'));
        self::assertSame(1, $change->forget('mod', 'ghost'));
        self::assertSame('ghost', $change->author());

        $response = new IdeaUpdate('01JKE00000000000000000000B', self::I1, 'mod', null, null, 'Seen.', self::at('10:00'));
        self::assertNull($response->from());
        self::assertNull($response->to());
        self::assertNull(new IdeaUpdate('01JKE00000000000000000000C', self::I1, 'mod', IdeaStatus::Open, IdeaStatus::Planned, null, self::at('10:00'))->text());

        self::assertThrown(InvalidIdea::class, 'A change of status names the status before and the status after.', static fn (): IdeaUpdate => new IdeaUpdate('01JKE00000000000000000000D', self::I1, 'mod', IdeaStatus::Open, null, 'Text.', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'A change of status names the status before and the status after.', static fn (): IdeaUpdate => new IdeaUpdate('01JKE00000000000000000000D', self::I1, 'mod', null, IdeaStatus::Open, 'Text.', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'An update changes the status, responds, or both.', static fn (): IdeaUpdate => new IdeaUpdate('01JKE00000000000000000000D', self::I1, 'mod', null, null, null, self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'update identifier', static fn (): IdeaUpdate => new IdeaUpdate('x', self::I1, 'mod', null, null, 'Text.', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'idea identifier', static fn (): IdeaUpdate => new IdeaUpdate('01JKE00000000000000000000D', 'x', 'mod', null, null, 'Text.', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'A member', static fn (): IdeaUpdate => new IdeaUpdate('01JKE00000000000000000000D', self::I1, '', null, null, 'Text.', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'A response', static fn (): IdeaUpdate => new IdeaUpdate('01JKE00000000000000000000D', self::I1, 'mod', null, null, ' ', self::at('10:00')));
    }

    public function testAConsultation(): void
    {
        $consultation = new Consultation('01JKC00000000000000000000A', 'product', str_repeat('p', 64), ' Which? ', [self::I2, self::I1, self::I2], ConsultationBallot::Multiple, 'mod', self::at('10:00'), self::at('10:00:01'));

        self::assertSame(['01JKC00000000000000000000A', 'product', str_repeat('p', 64), 'Which?', [self::I2, self::I1], ConsultationBallot::Multiple, 'mod'], [$consultation->id(), $consultation->board(), $consultation->pollId(), $consultation->question(), $consultation->ideaIds(), $consultation->ballot(), $consultation->openedBy()]);
        self::assertEquals(self::at('10:00'), $consultation->openedAt());
        self::assertEquals(self::at('10:00:01'), $consultation->closesAt());
        self::assertTrue($consultation->isOpen());
        self::assertTrue($consultation->includes(self::I1));
        self::assertFalse($consultation->includes('01JKA00000000000000000000C'));
        self::assertNull($consultation->result());
        self::assertNull($consultation->closedAt());
        self::assertNull($consultation->closedBy());
        self::assertNull(new Consultation('01JKC00000000000000000000A', 'product', 'p', 'Which?', [self::I1, self::I2], ConsultationBallot::Single, 'mod', self::at('10:00'))->closesAt());

        $result = new ConsultationResult(2, [self::I1 => ['score' => 2, 'place' => 1], self::I2 => ['score' => 0, 'place' => 2]]);
        self::assertTrue($consultation->close($result, 'lead', self::at('11:00')));
        self::assertFalse($consultation->close(new ConsultationResult(0, []), null, self::at('12:00')));
        self::assertFalse($consultation->isOpen());
        self::assertEquals($result, $consultation->result());
        self::assertSame('lead', $consultation->closedBy());
        self::assertEquals(self::at('11:00'), $consultation->closedAt());

        self::assertSame(2, $consultation->forget('lead', 'ghost') + $consultation->forget('mod', 'ghost'));
        self::assertSame(0, $consultation->forget('mod', 'ghost'));
        $people = static fn (Consultation $consultation): array => [$consultation->openedBy(), $consultation->closedBy()];
        self::assertSame(['ghost', 'ghost'], $people($consultation));

        $quiet = new Consultation('01JKC00000000000000000000B', 'product', 'p', 'Which?', [self::I1, self::I2], ConsultationBallot::Single, 'mod', self::at('10:00'));
        $quiet->close(new ConsultationResult(0, []), null, self::at('11:00'));
        self::assertNull($quiet->closedBy());
        self::assertSame(1, $quiet->forget('mod', 'ghost'));
    }

    public function testAConsultationChecksWhatItIsGiven(): void
    {
        $ideas = [self::I1, self::I2];

        self::assertThrown(InvalidIdea::class, 'The identifier of a poll is 1 to 64 bytes.', static fn (): Consultation => new Consultation('01JKC00000000000000000000A', 'product', '', 'Which?', $ideas, ConsultationBallot::Single, 'mod', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'The identifier of a poll is 1 to 64 bytes.', static fn (): Consultation => new Consultation('01JKC00000000000000000000A', 'product', str_repeat('p', 65), 'Which?', $ideas, ConsultationBallot::Single, 'mod', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'A consultation closes after it opens.', static fn (): Consultation => new Consultation('01JKC00000000000000000000A', 'product', 'p', 'Which?', $ideas, ConsultationBallot::Single, 'mod', self::at('10:00'), self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'consultation identifier', static fn (): Consultation => new Consultation('x', 'product', 'p', 'Which?', $ideas, ConsultationBallot::Single, 'mod', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'A board key', static fn (): Consultation => new Consultation('01JKC00000000000000000000A', '', 'p', 'Which?', $ideas, ConsultationBallot::Single, 'mod', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'A question', static fn (): Consultation => new Consultation('01JKC00000000000000000000A', 'product', 'p', '', $ideas, ConsultationBallot::Single, 'mod', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'A member', static fn (): Consultation => new Consultation('01JKC00000000000000000000A', 'product', 'p', 'Which?', $ideas, ConsultationBallot::Single, '', self::at('10:00')));
        self::assertThrown(InvalidIdea::class, 'A member', static fn (): bool => new Consultation('01JKC00000000000000000000A', 'product', 'p', 'Which?', $ideas, ConsultationBallot::Single, 'mod', self::at('10:00'))->close(new ConsultationResult(0, []), '', self::at('11:00')));
    }

    public function testTheIdeasOfAConsultation(): void
    {
        $twenty = array_map(static fn (int $n): string => \sprintf('01JKA0000000000000000000%02d', $n), range(10, 29));

        self::assertSame($twenty, Consultation::ideas($twenty));
        self::assertThrown(InvalidIdea::class, 'A consultation offers 2 to 20 different ideas.', static fn (): array => Consultation::ideas([...$twenty, '01JKA00000000000000000009Z']));
        self::assertThrown(InvalidIdea::class, 'A consultation offers 2 to 20 different ideas.', static fn (): array => Consultation::ideas([self::I1]));
        self::assertThrown(InvalidIdea::class, 'idea identifier', static fn (): array => Consultation::ideas([self::I1, 'x']));
    }

    public function testAResult(): void
    {
        $result = new ConsultationResult(3, [self::I1 => ['score' => 2, 'place' => 1], self::I2 => ['score' => 2, 'place' => 1], '01JKA00000000000000000000C' => ['score' => 1, 'place' => 3]]);

        self::assertSame([self::I1, self::I2], $result->winners());
        self::assertSame(['ballots' => 3, 'standings' => [['idea' => self::I1, 'score' => 2, 'place' => 1], ['idea' => self::I2, 'score' => 2, 'place' => 1], ['idea' => '01JKA00000000000000000000C', 'score' => 1, 'place' => 3]]], $result->toArray());
        self::assertEquals($result, ConsultationResult::fromArray($result->toArray()));
        self::assertSame([], new ConsultationResult(0, [self::I1 => ['score' => 0, 'place' => 1]])->winners());
        self::assertThrown(InvalidIdea::class, 'A result counts 0 ballots or more.', static fn (): ConsultationResult => new ConsultationResult(-1, []));
        self::assertThrown(InvalidIdea::class, 'A place is 1 or more.', static fn (): ConsultationResult => new ConsultationResult(1, [self::I1 => ['score' => 1, 'place' => 0]]));
        self::assertThrown(InvalidIdea::class, 'idea identifier', static fn (): ConsultationResult => new ConsultationResult(1, ['x' => ['score' => 1, 'place' => 1]]));
    }

    private function idea(): Idea
    {
        return new Idea(self::I1, 'product', 'ana', 'A dark theme please', 'Its text.', self::at('10:00'));
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-03 '.$time.' UTC');
    }
}
