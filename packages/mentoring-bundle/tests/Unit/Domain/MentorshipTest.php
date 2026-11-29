<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\MentoringBundle\Domain\Exception\InvalidMentoring;
use Phil\MentoringBundle\Domain\Model\Mentorship;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\MentorshipStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(Mentorship::class)]
#[CoversClass(MentorshipStatus::class)]
final class MentorshipTest extends TestCase
{
    private function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment.' UTC');
    }

    /**
     * @return list<array{title: string, reached_at: string|null}>
     */
    private function goalsOf(Mentorship $mentorship): array
    {
        return $mentorship->goals();
    }

    private function proposed(): Mentorship
    {
        return Mentorship::propose(Program::create('Program', $this->at('2026-11-01 08:00')), 'ada', 'grace', $this->at('2026-11-01 12:00'));
    }

    private function active(): Mentorship
    {
        $mentorship = $this->proposed();
        $mentorship->accept('ada', $this->at('2026-11-02 09:00'));
        $mentorship->accept('grace', $this->at('2026-11-02 10:00'));

        return $mentorship;
    }

    public function testAProposalWaitsForBothPeople(): void
    {
        $program = Program::create('Program', $this->at('2026-11-01 08:00'));
        $mentorship = Mentorship::propose($program, 'ada', 'grace', $this->at('2026-11-01 12:00'));

        self::assertTrue(Uuid::isValid($mentorship->id));
        self::assertSame($program, $mentorship->program());
        self::assertSame(['ada', 'grace'], [$mentorship->mentor(), $mentorship->mentee()]);
        self::assertSame(MentorshipStatus::Proposed, $mentorship->status());
        self::assertEquals($this->at('2026-11-01 12:00'), $mentorship->proposedAt());
        self::assertSame([[], null, null, null, null], [$mentorship->goals(), $mentorship->frequencyDays(), $mentorship->endsOn(), $mentorship->startedAt(), $mentorship->endedAt()]);
        self::assertTrue($mentorship->involves('ada'));
        self::assertTrue($mentorship->involves('grace'));
        self::assertFalse($mentorship->involves('linus'));

        self::assertFalse($mentorship->accept('grace', $this->at('2026-11-02 09:00')));
        self::assertTrue($mentorship->acceptedBy('grace'));
        self::assertFalse($mentorship->acceptedBy('ada'));
        self::assertFalse($mentorship->acceptedBy('linus'));
        self::assertSame(MentorshipStatus::Proposed, $mentorship->status());
        self::assertNull($mentorship->startedAt());

        self::assertFalse($mentorship->accept('grace', $this->at('2026-11-02 09:30')), 'accepting twice starts nothing');

        self::assertTrue($mentorship->accept('ada', $this->at('2026-11-02 10:00')));
        self::assertTrue($mentorship->acceptedBy('ada'));
        self::assertSame(MentorshipStatus::Active, $mentorship->status());
        self::assertEquals($this->at('2026-11-02 10:00'), $mentorship->startedAt());
        self::assertNull($mentorship->endedAt());
    }

    public function testTheMentorAcceptingAloneStartsNothing(): void
    {
        $mentorship = $this->proposed();

        self::assertFalse($mentorship->accept('ada', $this->at('2026-11-02 09:00')));
        self::assertTrue($mentorship->acceptedBy('ada'));
        self::assertFalse($mentorship->acceptedBy('grace'));
        self::assertSame(MentorshipStatus::Proposed, $mentorship->status());
    }

    public function testNobodyElseAccepts(): void
    {
        $mentorship = $this->proposed();

        try {
            $mentorship->accept('linus', $this->at('2026-11-02 09:00'));
            self::fail('A stranger does not accept.');
        } catch (InvalidMentoring $invalidMentoring) {
            self::assertSame('Only the mentor or the mentee accepts a mentorship.', $invalidMentoring->getMessage());
        }

        $active = $this->active();
        $this->expectExceptionObject(InvalidMentoring::because('Only a proposed mentorship is accepted.'));
        $active->accept('ada', $this->at('2026-11-03 09:00'));
    }

    public function testAPersonDoesNotMentorThemselves(): void
    {
        $this->expectExceptionObject(InvalidMentoring::because('A person does not mentor themselves.'));
        Mentorship::propose(Program::create('Program', $this->at('2026-11-01 08:00')), 'ada', 'ada', $this->at('2026-11-01 12:00'));
    }

    public function testParticipantsAreChecked(): void
    {
        $this->expectException(InvalidMentoring::class);
        Mentorship::propose(Program::create('Program', $this->at('2026-11-01 08:00')), 'ada', 'grace@example.org', $this->at('2026-11-01 12:00'));
    }

    public function testAProposalIsDeclined(): void
    {
        $mentorship = $this->proposed();
        $mentorship->decline($this->at('2026-11-03 09:00'));

        self::assertSame(MentorshipStatus::Declined, $mentorship->status());
        self::assertEquals($this->at('2026-11-03 09:00'), $mentorship->endedAt());
        self::assertFalse($mentorship->status()->isLive());

        $active = $this->active();
        $this->expectExceptionObject(InvalidMentoring::because('Only a proposed mentorship is declined.'));
        $active->decline($this->at('2026-11-03 09:00'));
    }

    public function testTheAgreementKeepsTheGoalsReached(): void
    {
        $mentorship = $this->proposed();
        $now = $this->at('2026-11-01 13:00');
        $mentorship->agree([' Speak at a meetup ', 'Ship a package'], 14, $this->at('2027-05-01 00:00'), $now);

        self::assertSame([['title' => 'Speak at a meetup', 'reached_at' => null], ['title' => 'Ship a package', 'reached_at' => null]], $mentorship->goals());
        self::assertSame(14, $mentorship->frequencyDays());
        self::assertEquals($this->at('2027-05-01 00:00'), $mentorship->endsOn());

        $mentorship->accept('ada', $now);
        $mentorship->accept('grace', $now);

        self::assertTrue($mentorship->reach(1, $this->at('2026-12-01 10:00')));
        self::assertFalse($mentorship->reach(1, $this->at('2026-12-02 10:00')), 'a goal reached stays as it was');
        self::assertSame([['title' => 'Speak at a meetup', 'reached_at' => null], ['title' => 'Ship a package', 'reached_at' => '2026-12-01T10:00:00+00:00']], $this->goalsOf($mentorship));

        $mentorship->agree(['Ship a package', 'Write a talk'], null, null, $now);
        self::assertSame([['title' => 'Ship a package', 'reached_at' => '2026-12-01T10:00:00+00:00'], ['title' => 'Write a talk', 'reached_at' => null]], $mentorship->goals());
        self::assertNull($mentorship->frequencyDays());
        self::assertNull($mentorship->endsOn());
    }

    public function testTheAgreementBounds(): void
    {
        $mentorship = $this->proposed();
        $now = $this->at('2026-11-01 13:00');
        $mentorship->agree(array_map(static fn (int $n): string => 'Goal '.$n, range(1, 10)), 1, null, $now);
        self::assertCount(10, $mentorship->goals());
        $mentorship->agree([str_repeat('é', 200)], 365, $this->at('2026-11-01 13:00:01'), $now);
        self::assertSame(365, $mentorship->frequencyDays());

        $refusals = [
            [array_map(static fn (int $n): string => 'Goal '.$n, range(1, 11)), null, null, 'An agreement holds at most 10 goals.'],
            [[' '], null, null, 'A goal has 1 to 200 characters.'],
            [[str_repeat('é', 201)], null, null, 'A goal has 1 to 200 characters.'],
            [[], 0, null, 'The people of a mentorship meet every 1 to 365 days.'],
            [[], 366, null, 'The people of a mentorship meet every 1 to 365 days.'],
            [[], null, $now, 'An agreement ends in the future.'],
        ];

        foreach ($refusals as [$goals, $frequency, $endsOn, $message]) {
            try {
                $mentorship->agree($goals, $frequency, $endsOn, $now);
                self::fail($message);
            } catch (InvalidMentoring $invalid) {
                self::assertSame($message, $invalid->getMessage());
            }
        }

        self::assertSame(365, $mentorship->frequencyDays(), 'a refused agreement changes nothing');
    }

    public function testAClosedMentorshipKeepsItsAgreement(): void
    {
        $mentorship = $this->active();
        $mentorship->complete($this->at('2027-01-01 10:00'));

        $this->expectExceptionObject(InvalidMentoring::because('A closed mentorship keeps its agreement.'));
        $mentorship->agree(['Goal'], null, null, $this->at('2027-01-02 10:00'));
    }

    public function testOnlyAnActiveMentorshipReachesAGoalItHolds(): void
    {
        $mentorship = $this->proposed();
        $mentorship->agree(['Goal'], null, null, $this->at('2026-11-01 13:00'));

        try {
            $mentorship->reach(0, $this->at('2026-11-01 14:00'));
            self::fail('A proposal reaches nothing.');
        } catch (InvalidMentoring $invalidMentoring) {
            self::assertSame('Only an active mentorship reaches its goals.', $invalidMentoring->getMessage());
        }

        $mentorship->accept('ada', $this->at('2026-11-02 09:00'));
        $mentorship->accept('grace', $this->at('2026-11-02 09:00'));

        foreach ([1, -1] as $goal) {
            try {
                $mentorship->reach($goal, $this->at('2026-11-03 09:00'));
                self::fail('No such goal.');
            } catch (InvalidMentoring $invalid) {
                self::assertSame('The agreement holds no such goal.', $invalid->getMessage());
            }
        }
    }

    public function testAnActiveMentorshipIsCompleted(): void
    {
        $mentorship = $this->active();
        $mentorship->complete($this->at('2027-01-01 10:00'));

        self::assertSame(MentorshipStatus::Completed, $mentorship->status());
        self::assertEquals($this->at('2027-01-01 10:00'), $mentorship->endedAt());

        $proposed = $this->proposed();
        $this->expectExceptionObject(InvalidMentoring::because('Only an active mentorship is completed.'));
        $proposed->complete($this->at('2027-01-01 10:00'));
    }

    public function testALiveMentorshipIsWithdrawnOnce(): void
    {
        $proposed = $this->proposed();
        $proposed->withdraw($this->at('2026-11-05 10:00'));
        self::assertSame(MentorshipStatus::Withdrawn, $proposed->status());
        self::assertEquals($this->at('2026-11-05 10:00'), $proposed->endedAt());

        $active = $this->active();
        $active->withdraw($this->at('2026-11-06 10:00'));
        self::assertSame(MentorshipStatus::Withdrawn, $active->status());

        $this->expectExceptionObject(InvalidMentoring::because('A closed mentorship is not withdrawn.'));
        $active->withdraw($this->at('2026-11-07 10:00'));
    }

    public function testTheLiveStatuses(): void
    {
        self::assertSame(
            ['proposed' => true, 'active' => true, 'completed' => false, 'withdrawn' => false, 'declined' => false],
            array_combine(array_map(static fn (MentorshipStatus $status): string => $status->value, MentorshipStatus::cases()), array_map(static fn (MentorshipStatus $status): bool => $status->isLive(), MentorshipStatus::cases())),
        );
    }
}
