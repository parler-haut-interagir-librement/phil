<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\MentoringBundle\Application\Exception\MentoringRefused;
use Phil\MentoringBundle\Application\Exception\NotFound;
use Phil\MentoringBundle\Application\Mentoring;
use Phil\MentoringBundle\Application\Suggestion;
use Phil\MentoringBundle\Domain\Event\GoalReached;
use Phil\MentoringBundle\Domain\Event\MeetingRecorded;
use Phil\MentoringBundle\Domain\Event\MentorshipCompleted;
use Phil\MentoringBundle\Domain\Event\MentorshipDeclined;
use Phil\MentoringBundle\Domain\Event\MentorshipProposed;
use Phil\MentoringBundle\Domain\Event\MentorshipStarted;
use Phil\MentoringBundle\Domain\Event\MentorshipWithdrawn;
use Phil\MentoringBundle\Domain\Event\SharedNoteAdded;
use Phil\MentoringBundle\Domain\Exception\InvalidMentoring;
use Phil\MentoringBundle\Domain\Model\Meeting;
use Phil\MentoringBundle\Domain\Model\Mentorship;
use Phil\MentoringBundle\Domain\Model\Note;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\MentorshipStatus;
use Phil\MentoringBundle\Domain\Status\RefusalReason;
use Phil\MentoringBundle\Domain\Status\Role;
use Phil\MentoringBundle\Domain\Status\Visibility;
use Phil\MentoringBundle\Tests\Unit\Fixture\InMemoryMeetings;
use Phil\MentoringBundle\Tests\Unit\Fixture\InMemoryMentorships;
use Phil\MentoringBundle\Tests\Unit\Fixture\InMemoryNotes;
use Phil\MentoringBundle\Tests\Unit\Fixture\InMemoryProfiles;
use Phil\MentoringBundle\Tests\Unit\Fixture\InMemoryPrograms;
use Phil\MentoringBundle\Tests\Unit\Fixture\RecordingEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Mentoring::class)]
#[CoversClass(MentorshipProposed::class)]
#[CoversClass(MentorshipStarted::class)]
#[CoversClass(MentorshipDeclined::class)]
#[CoversClass(MentorshipCompleted::class)]
#[CoversClass(MentorshipWithdrawn::class)]
#[CoversClass(MeetingRecorded::class)]
#[CoversClass(SharedNoteAdded::class)]
#[CoversClass(GoalReached::class)]
final class MentoringTest extends TestCase
{
    private InMemoryPrograms $programs;

    private InMemoryProfiles $profiles;

    private InMemoryMentorships $mentorships;

    private InMemoryMeetings $meetings;

    private InMemoryNotes $notes;

    private MockClock $clock;

    private RecordingEvents $events;

    private Mentoring $mentoring;

    private Program $program;

    protected function setUp(): void
    {
        $this->programs = new InMemoryPrograms();
        $this->profiles = new InMemoryProfiles();
        $this->mentorships = new InMemoryMentorships();
        $this->meetings = new InMemoryMeetings();
        $this->notes = new InMemoryNotes();
        $this->clock = new MockClock('2026-11-01 12:00:00 UTC');
        $this->events = new RecordingEvents();
        $this->mentoring = $this->mentoring();
        $this->program = $this->mentoring->createProgram('Program');
    }

    private function mentoring(int $maxMentees = 5, int $maxSuggestions = 10): Mentoring
    {
        return new Mentoring($this->programs, $this->profiles, $this->mentorships, $this->meetings, $this->notes, $this->clock, $this->events, $maxMentees, $maxSuggestions);
    }

    /**
     * @param list<string> $topics
     */
    private function pair(string $mentor = 'ada', string $mentee = 'grace', array $topics = ['php'], int $capacity = 2): void
    {
        $this->mentoring->declare($this->program->id, $mentor, Role::Mentor, $topics, ['en'], $capacity);
        $this->mentoring->declare($this->program->id, $mentee, Role::Mentee, $topics, ['en']);
    }

    private function active(): Mentorship
    {
        $this->pair();
        $mentorship = $this->mentoring->propose($this->program->id, 'ada', 'grace', 'ada');
        $this->mentoring->accept($mentorship->id, 'grace');
        $this->events->events = [];

        return $mentorship;
    }

    private function refusal(RefusalReason $reason): MentoringRefused
    {
        return new MentoringRefused($reason);
    }

    public function testAProgramIsCreatedAndSaved(): void
    {
        self::assertSame('Program', $this->program->title());
        self::assertSame($this->program, $this->programs->get($this->program->id));
        self::assertEquals($this->clock->now(), $this->program->createdAt());
    }

    public function testDeclaringCreatesAProfileThenReplacesItsCriteria(): void
    {
        $profile = $this->mentoring->declare($this->program->id, 'ada', Role::Mentor, ['php'], ['en'], 5);

        self::assertSame($profile, $this->profiles->get($profile->id));
        self::assertSame([['php'], ['en'], 5], [$profile->topics(), $profile->languages(), $profile->capacity()]);
        self::assertEquals($this->clock->now(), $profile->createdAt());

        $again = $this->mentoring->declare($this->program->id, 'ada', Role::Mentor, ['go'], ['fr'], 2);
        self::assertSame($profile, $again);
        self::assertSame([['go'], ['fr'], 2], [$profile->topics(), $profile->languages(), $profile->capacity()]);
        self::assertCount(1, $this->profiles->profiles);

        $mentee = $this->mentoring->declare($this->program->id, 'ada', Role::Mentee, [], []);
        self::assertNotSame($profile, $mentee);
        self::assertSame(1, $mentee->capacity());
        self::assertCount(2, $this->profiles->profiles);
    }

    public function testACapacityAboveTheMaximumIsRefused(): void
    {
        $this->expectExceptionObject(InvalidMentoring::because('A mentor holds at most 5 mentorships.'));
        $this->mentoring->declare($this->program->id, 'ada', Role::Mentor, [], [], 6);
    }

    public function testDeclaringInAProgramThatDoesNotExist(): void
    {
        $this->expectExceptionObject(NotFound::program('nope'));
        $this->mentoring->declare('nope', 'ada', Role::Mentor, [], []);
    }

    public function testAProfileIsOpenedAndClosed(): void
    {
        $profile = $this->mentoring->declare($this->program->id, 'ada', Role::Mentor, [], [], 1);

        self::assertFalse($this->mentoring->open($profile->id, false)->isOpen());
        self::assertTrue($this->mentoring->open($profile->id, true)->isOpen());

        $this->expectExceptionObject(NotFound::profile('nope'));
        $this->mentoring->open('nope', true);
    }

    public function testSuggestionsReadTheOpenMentorsTheirLoadAndTheLiveMentorship(): void
    {
        $this->pair('ada', 'grace', ['php'], 1);
        $this->mentoring->declare($this->program->id, 'bob', Role::Mentor, ['php'], ['en'], 2);
        $this->mentoring->declare($this->program->id, 'cid', Role::Mentor, ['php'], ['en'], 2);
        $this->mentoring->declare($this->program->id, 'linus', Role::Mentee, ['php'], ['en']);
        $this->mentoring->propose($this->program->id, 'cid', 'linus');

        $names = static fn (array $suggestions): array => array_map(static fn (Suggestion $suggestion): string => $suggestion->mentor->participant(), $suggestions);

        self::assertSame(['ada', 'bob', 'cid'], $names($this->mentoring->suggest($this->program->id, 'grace')));
        self::assertSame([Mentoring::CANDIDATES], $this->profiles->limits);
        self::assertSame(['ada', 'bob'], $names($this->mentoring->suggest($this->program->id, 'linus')), 'the mentor already proposed is left out');
        self::assertSame(['ada'], $names($this->mentoring->suggest($this->program->id, 'grace', 1)));

        $this->mentoring->propose($this->program->id, 'ada', 'grace');
        $suggestions = $this->mentoring->suggest($this->program->id, 'linus');
        self::assertSame(['bob'], $names($suggestions), 'a full mentor is left out');
        self::assertSame(0, $suggestions[0]->load);
        self::assertSame(1, $this->mentoring->suggest($this->program->id, 'grace')[1]->load, 'cid holds one');
    }

    public function testSuggestionsStopAtTheMaximum(): void
    {
        foreach (['a', 'b', 'c'] as $mentor) {
            $this->mentoring->declare($this->program->id, $mentor, Role::Mentor, [], [], 1);
        }

        $this->mentoring->declare($this->program->id, 'grace', Role::Mentee, [], []);

        self::assertCount(2, $this->mentoring(maxSuggestions: 2)->suggest($this->program->id, 'grace', 10));
        self::assertCount(3, $this->mentoring->suggest($this->program->id, 'grace'));
    }

    public function testSuggestionsNeedAMenteeProfile(): void
    {
        $this->mentoring->declare($this->program->id, 'grace', Role::Mentor, [], [], 1);

        $this->expectExceptionObject($this->refusal(RefusalReason::NoMenteeProfile));
        $this->mentoring->suggest($this->program->id, 'grace');
    }

    public function testAProposalAcceptedByBothStarts(): void
    {
        $this->pair();
        $mentorship = $this->mentoring->propose($this->program->id, 'ada', 'grace');

        self::assertSame($mentorship, $this->mentorships->get($mentorship->id));
        self::assertSame(MentorshipStatus::Proposed, $mentorship->status());
        self::assertEquals([new MentorshipProposed($mentorship->id, $this->program->id)], $this->events->events);
        self::assertSame(['grace', 'ada'], $this->profiles->locked, 'the mentee is locked, then the mentor');
        self::assertSame([], $this->profiles->held);

        $this->clock->modify('2026-11-02 09:00 UTC');
        $this->mentoring->accept($mentorship->id, 'ada');
        self::assertSame(MentorshipStatus::Proposed, $mentorship->status());
        self::assertTrue($mentorship->acceptedBy('ada'));
        self::assertCount(1, $this->events->events);

        $saves = $this->mentorships->saves;
        $this->mentoring->accept($mentorship->id, 'grace');
        self::assertSame($saves + 1, $this->mentorships->saves);
        self::assertSame(MentorshipStatus::Active, $mentorship->status());
        self::assertEquals(new DateTimeImmutable('2026-11-02 09:00 UTC'), $mentorship->startedAt());
        self::assertEquals([new MentorshipProposed($mentorship->id, $this->program->id), new MentorshipStarted($mentorship->id)], $this->events->events);
    }

    public function testAcceptingIsSavedBeforeTheSecondAcceptance(): void
    {
        $this->pair();
        $mentorship = $this->mentoring->propose($this->program->id, 'ada', 'grace');
        $saves = $this->mentorships->saves;

        $this->mentoring->accept($mentorship->id, 'ada');
        self::assertSame($saves + 1, $this->mentorships->saves);
    }

    public function testAProposalByOneOfThemCountsAsTheirAcceptance(): void
    {
        $this->pair();
        $mentorship = $this->mentoring->propose($this->program->id, 'ada', 'grace', 'grace');

        self::assertTrue($mentorship->acceptedBy('grace'));
        self::assertFalse($mentorship->acceptedBy('ada'));

        $this->mentoring->declare($this->program->id, 'bob', Role::Mentor, [], [], 1);
        $this->mentoring->declare($this->program->id, 'linus', Role::Mentee, [], []);

        $other = $this->mentoring->propose($this->program->id, 'bob', 'linus', 'someone-else');
        self::assertFalse($other->acceptedBy('bob'));
        self::assertFalse($other->acceptedBy('linus'));
    }

    public function testProposingTheSamePairTwiceGivesTheSameMentorship(): void
    {
        $this->pair();
        $mentorship = $this->mentoring->propose($this->program->id, 'ada', 'grace');
        $this->events->events = [];

        self::assertSame($mentorship, $this->mentoring->propose($this->program->id, 'ada', 'grace', 'grace'));
        self::assertSame([], $this->events->events);
        self::assertFalse($mentorship->acceptedBy('grace'), 'the same mentorship comes back unchanged');
        self::assertCount(1, $this->mentorships->mentorships);
    }

    public function testAProposalIsRefused(): void
    {
        $this->pair('ada', 'grace', ['php'], 1);
        $this->mentoring->declare($this->program->id, 'linus', Role::Mentee, [], []);
        $bob = $this->mentoring->declare($this->program->id, 'bob', Role::Mentor, [], [], 1);
        $this->mentoring->declare($this->program->id, 'mentee-only', Role::Mentee, [], []);
        $this->mentoring->propose($this->program->id, 'ada', 'grace');

        $refusals = [
            ['ada', 'nobody', RefusalReason::NoMenteeProfile],
            ['mentee-only', 'linus', RefusalReason::NoMentorProfile],
            ['ada', 'linus', RefusalReason::MentorFull],
            ['bob', 'grace', RefusalReason::MenteeTaken],
        ];

        foreach ($refusals as [$mentor, $mentee, $reason]) {
            try {
                $this->mentoring->propose($this->program->id, $mentor, $mentee);
                self::fail($reason->value);
            } catch (MentoringRefused $refused) {
                self::assertSame($reason, $refused->reason, $reason->value);
            }
        }

        $this->mentoring->open($bob->id, false);

        try {
            $this->mentoring->propose($this->program->id, 'bob', 'linus');
            self::fail('closed');
        } catch (MentoringRefused $mentoringRefused) {
            self::assertSame(RefusalReason::MentorClosed, $mentoringRefused->reason);
        }

        self::assertCount(1, $this->mentorships->mentorships);
        self::assertSame([], $this->profiles->held, 'every lock is let go');

        $this->expectExceptionObject(NotFound::program('nope'));
        $this->mentoring->propose('nope', 'ada', 'grace');
    }

    public function testAMentorTakesUpToTheirCapacity(): void
    {
        $this->pair('ada', 'grace', ['php'], 2);
        $this->mentoring->declare($this->program->id, 'linus', Role::Mentee, [], []);
        $this->mentoring->declare($this->program->id, 'third', Role::Mentee, [], []);

        $this->mentoring->propose($this->program->id, 'ada', 'grace');

        $second = $this->mentoring->propose($this->program->id, 'ada', 'linus');
        self::assertSame('linus', $second->mentee());

        try {
            $this->mentoring->propose($this->program->id, 'ada', 'third');
            self::fail('full');
        } catch (MentoringRefused $mentoringRefused) {
            self::assertSame(RefusalReason::MentorFull, $mentoringRefused->reason);
        }

        $this->mentoring->decline($second->id, 'linus');
        self::assertSame('third', $this->mentoring->propose($this->program->id, 'ada', 'third')->mentee(), 'a declined proposal frees its place');
    }

    public function testAProposalIsDeclined(): void
    {
        $this->pair();
        $mentorship = $this->mentoring->propose($this->program->id, 'ada', 'grace');
        $this->clock->modify('2026-11-03 09:00 UTC');

        $this->mentoring->decline($mentorship->id, 'grace');
        self::assertSame(MentorshipStatus::Declined, $mentorship->status());
        self::assertEquals(new DateTimeImmutable('2026-11-03 09:00 UTC'), $mentorship->endedAt());
        self::assertEquals(new MentorshipDeclined($mentorship->id), $this->events->events[1]);
        self::assertSame(2, $this->mentorships->saves);
    }

    public function testOnlyItsPeopleActOnAMentorship(): void
    {
        $mentorship = $this->active();
        $calls = [
            fn (): Mentorship => $this->mentoring->accept($mentorship->id, 'linus'),
            fn (): Mentorship => $this->mentoring->decline($mentorship->id, 'linus'),
            fn (): Mentorship => $this->mentoring->agree($mentorship->id, 'linus', []),
            fn (): Mentorship => $this->mentoring->reachGoal($mentorship->id, 'linus', 0),
            fn (): Meeting => $this->mentoring->recordMeeting($mentorship->id, 'linus', new DateTimeImmutable('2026-11-01 10:00 UTC'), new DateTimeImmutable('2026-11-01 11:00 UTC')),
            fn (): array => $this->mentoring->meetings($mentorship->id, 'linus'),
            fn (): Note => $this->mentoring->addNote($mentorship->id, 'linus', 'Hello'),
            fn (): array => $this->mentoring->notes($mentorship->id, 'linus'),
            fn (): Mentorship => $this->mentoring->complete($mentorship->id, 'linus'),
            fn (): Mentorship => $this->mentoring->withdraw($mentorship->id, 'linus'),
        ];

        foreach ($calls as $index => $call) {
            try {
                $call();
                self::fail((string) $index);
            } catch (MentoringRefused $refused) {
                self::assertSame(RefusalReason::NotAParticipant, $refused->reason);
            }
        }

        self::assertSame(MentorshipStatus::Active, $mentorship->status());
        self::assertSame([], $this->events->events);

        $this->expectExceptionObject(NotFound::mentorship('nope'));
        $this->mentoring->accept('nope', 'ada');
    }

    public function testTheAgreementAndItsGoals(): void
    {
        $mentorship = $this->active();
        $saves = $this->mentorships->saves;

        $this->mentoring->agree($mentorship->id, 'grace', ['Speak', 'Ship'], 14, new DateTimeImmutable('2027-01-01 UTC'));
        self::assertSame($saves + 1, $this->mentorships->saves);
        self::assertSame(['Speak', 'Ship'], array_column($mentorship->goals(), 'title'));
        self::assertSame(14, $mentorship->frequencyDays());
        self::assertEquals(new DateTimeImmutable('2027-01-01 UTC'), $mentorship->endsOn());

        $this->mentoring->agree($mentorship->id, 'ada', ['Speak']);
        self::assertNull($mentorship->frequencyDays());
        self::assertNull($mentorship->endsOn());

        $this->clock->modify('2026-12-01 10:00 UTC');
        $saves = $this->mentorships->saves;
        $this->mentoring->reachGoal($mentorship->id, 'grace', 0);
        self::assertSame($saves + 1, $this->mentorships->saves);
        self::assertSame('2026-12-01T10:00:00+00:00', $mentorship->goals()[0]['reached_at']);
        self::assertEquals([new GoalReached($mentorship->id, 0)], $this->events->events);

        $this->mentoring->reachGoal($mentorship->id, 'ada', 0);
        self::assertSame($saves + 1, $this->mentorships->saves, 'a goal reached already is not saved again');
        self::assertCount(1, $this->events->events);
    }

    public function testMeetingsAndTheNextOneDue(): void
    {
        $mentorship = $this->active();
        self::assertNull($this->mentoring->nextMeetingDue($mentorship->id), 'no frequency agreed');

        $this->mentoring->agree($mentorship->id, 'ada', [], 14);
        self::assertEquals(new DateTimeImmutable('2026-11-15 12:00 UTC'), $this->mentoring->nextMeetingDue($mentorship->id), 'fourteen days after the start');

        $this->clock->modify('2026-11-20 12:00 UTC');
        $first = $this->mentoring->recordMeeting($mentorship->id, 'grace', new DateTimeImmutable('2026-11-10 09:00 UTC'), new DateTimeImmutable('2026-11-10 10:00 UTC'));
        $second = $this->mentoring->recordMeeting($mentorship->id, 'ada', new DateTimeImmutable('2026-11-18 09:00 UTC'), new DateTimeImmutable('2026-11-18 09:45 UTC'));

        self::assertEquals([new MeetingRecorded($first->id, $mentorship->id), new MeetingRecorded($second->id, $mentorship->id)], $this->events->events);
        self::assertEquals(new DateTimeImmutable('2026-12-02 09:45 UTC'), $this->mentoring->nextMeetingDue($mentorship->id));
        self::assertSame([$second, $first], $this->mentoring->meetings($mentorship->id, 'grace'));
        self::assertSame([$second], $this->mentoring->meetings($mentorship->id, 'grace', 1));

        $this->mentoring->meetings($mentorship->id, 'grace', 0);
        $this->mentoring->meetings($mentorship->id, 'grace', 500);
        self::assertSame([20, 1, 1, 100], $this->meetings->limits);

        $this->mentoring->complete($mentorship->id, 'ada');
        self::assertNull($this->mentoring->nextMeetingDue($mentorship->id), 'a closed mentorship is due nothing');

        try {
            $this->mentoring->recordMeeting($mentorship->id, 'ada', new DateTimeImmutable('2026-11-19 09:00 UTC'), new DateTimeImmutable('2026-11-19 10:00 UTC'));
            self::fail('closed');
        } catch (InvalidMentoring $invalidMentoring) {
            self::assertSame('Only an active mentorship records its meetings.', $invalidMentoring->getMessage());
        }

        self::assertCount(2, $this->meetings->meetings);
    }

    public function testAProposalIsDueNoMeeting(): void
    {
        $this->pair();
        $mentorship = $this->mentoring->propose($this->program->id, 'ada', 'grace');
        $this->mentoring->agree($mentorship->id, 'ada', [], 7);

        self::assertNull($this->mentoring->nextMeetingDue($mentorship->id));

        $this->expectExceptionObject(NotFound::mentorship('nope'));
        $this->mentoring->nextMeetingDue('nope');
    }

    public function testNotesSharedAndPrivate(): void
    {
        $mentorship = $this->active();
        $private = $this->mentoring->addNote($mentorship->id, 'grace', 'Nervous.');
        $shared = $this->mentoring->addNote($mentorship->id, 'ada', 'Read chapter 3.', Visibility::Shared);

        self::assertSame(Visibility::Private, $private->visibility());
        self::assertSame([$private, $shared], $this->notes->notes);
        self::assertEquals([new SharedNoteAdded($shared->id, $mentorship->id)], $this->events->events, 'a private note sends no event');

        $bodies = static fn (array $notes): array => array_map(static fn (Note $note): string => $note->body(), $notes);
        self::assertSame(['Read chapter 3.', 'Nervous.'], $bodies($this->mentoring->notes($mentorship->id, 'grace')));
        self::assertSame(['Read chapter 3.'], $bodies($this->mentoring->notes($mentorship->id, 'ada')));
        self::assertSame(['Read chapter 3.'], $bodies($this->mentoring->notes($mentorship->id, 'grace', 1)));

        $this->mentoring->notes($mentorship->id, 'ada', -5);
        $this->mentoring->notes($mentorship->id, 'ada', 101);
        $this->mentoring->notes($mentorship->id, 'ada', 100);
        self::assertSame([20, 20, 1, 1, 100, 100], $this->notes->limits);
    }

    public function testCompletingAndWithdrawing(): void
    {
        $mentorship = $this->active();
        $this->clock->modify('2027-01-01 10:00 UTC');
        $saves = $this->mentorships->saves;

        $this->mentoring->complete($mentorship->id, 'grace');
        self::assertSame($saves + 1, $this->mentorships->saves);
        self::assertSame(MentorshipStatus::Completed, $mentorship->status());
        self::assertEquals(new DateTimeImmutable('2027-01-01 10:00 UTC'), $mentorship->endedAt());
        self::assertEquals([new MentorshipCompleted($mentorship->id)], $this->events->events);

        $this->mentoring->declare($this->program->id, 'linus', Role::Mentee, [], []);
        $proposed = $this->mentoring->propose($this->program->id, 'ada', 'linus');
        $this->events->events = [];
        $saves = $this->mentorships->saves;

        $this->mentoring->withdraw($proposed->id, 'ada');
        self::assertSame($saves + 1, $this->mentorships->saves);
        self::assertSame(MentorshipStatus::Withdrawn, $proposed->status());
        self::assertEquals(new DateTimeImmutable('2027-01-01 10:00 UTC'), $proposed->endedAt());
        self::assertEquals([new MentorshipWithdrawn($proposed->id)], $this->events->events);
    }

    public function testAParticipantsMentorships(): void
    {
        $this->pair();
        $this->mentoring->declare($this->program->id, 'linus', Role::Mentee, [], []);
        $first = $this->mentoring->propose($this->program->id, 'ada', 'grace');
        $second = $this->mentoring->propose($this->program->id, 'ada', 'linus');

        self::assertSame([$second, $first], $this->mentoring->mentorshipsOf('ada'));
        self::assertSame([$first], $this->mentoring->mentorshipsOf('grace'));
        self::assertSame([$second], $this->mentoring->mentorshipsOf('ada', 1));
        $this->mentoring->mentorshipsOf('ada', 0);
        $this->mentoring->mentorshipsOf('ada', 1_000);
        self::assertSame([20, 20, 1, 1, 100], $this->mentorships->limits);
        self::assertSame($first, $this->mentoring->mentorship($first->id));
    }

    public function testForgettingAParticipant(): void
    {
        $active = $this->active();
        $this->mentoring->declare($this->program->id, 'linus', Role::Mentee, [], []);
        $this->mentoring->declare($this->program->id, 'linus', Role::Mentor, [], [], 1);
        $this->mentoring->declare($this->program->id, 'bob', Role::Mentor, [], [], 1);

        $done = $this->mentoring->propose($this->program->id, 'bob', 'linus', 'bob');
        $this->mentoring->accept($done->id, 'linus');
        $this->mentoring->complete($done->id, 'bob');
        $this->mentoring->declare($this->program->id, 'third', Role::Mentee, [], []);

        $proposed = $this->mentoring->propose($this->program->id, 'linus', 'third');
        $this->mentoring->addNote($done->id, 'linus', 'Mine.');
        $kept = $this->mentoring->addNote($done->id, 'bob', 'Theirs.', Visibility::Shared);
        $this->events->events = [];
        $limits = $this->mentorships->limits;

        $this->mentoring->forget('linus');

        self::assertSame([...$limits, Mentoring::CANDIDATES], $this->mentorships->limits);
        self::assertSame(MentorshipStatus::Withdrawn, $proposed->status());
        self::assertSame(MentorshipStatus::Completed, $done->status(), 'a closed mentorship stays');
        self::assertSame(MentorshipStatus::Active, $active->status(), 'the others are left alone');
        self::assertEquals([new MentorshipWithdrawn($proposed->id)], $this->events->events);
        self::assertSame([$kept], $this->notes->notes);
        self::assertSame([], $this->profiles->ofParticipant('linus'));
        self::assertCount(1, $this->profiles->ofParticipant('bob'));
    }

    public function testWithoutAnEventDispatcher(): void
    {
        $mentoring = new Mentoring($this->programs, $this->profiles, $this->mentorships, $this->meetings, $this->notes, $this->clock);
        $mentoring->declare($this->program->id, 'ada', Role::Mentor, [], [], 5);

        try {
            $mentoring->declare($this->program->id, 'bob', Role::Mentor, [], [], 6);
            self::fail('The default maximum is five.');
        } catch (InvalidMentoring) {
        }

        $mentoring->declare($this->program->id, 'grace', Role::Mentee, [], []);
        $mentorship = $mentoring->propose($this->program->id, 'ada', 'grace', 'ada');
        $mentoring->accept($mentorship->id, 'grace');

        self::assertSame(MentorshipStatus::Active, $mentorship->status());
        self::assertSame([], $this->events->events);
    }

    public function testTheDefaultMaximumOfSuggestions(): void
    {
        $mentoring = new Mentoring($this->programs, $this->profiles, $this->mentorships, $this->meetings, $this->notes, $this->clock);

        foreach (range(1, 12) as $n) {
            $mentoring->declare($this->program->id, 'm'.$n, Role::Mentor, [], [], 1);
        }

        $mentoring->declare($this->program->id, 'grace', Role::Mentee, [], []);

        self::assertCount(10, $mentoring->suggest($this->program->id, 'grace', 50));
    }

    public function testTheDefaultsOfDeclaringAndSuggesting(): void
    {
        self::assertSame(1, $this->mentoring->declare($this->program->id, 'ada', Role::Mentor, [], [])->capacity());

        $mentoring = $this->mentoring(maxSuggestions: 50);

        foreach (range(1, 12) as $n) {
            $mentoring->declare($this->program->id, 'm'.$n, Role::Mentor, [], []);
        }

        $mentoring->declare($this->program->id, 'grace', Role::Mentee, [], []);

        self::assertCount(10, $mentoring->suggest($this->program->id, 'grace'));
    }

    public function testOpeningAProfileSavesIt(): void
    {
        $profile = $this->mentoring->declare($this->program->id, 'ada', Role::Mentor, [], []);
        $this->profiles->saved = [];

        $this->mentoring->open($profile->id, false);

        self::assertSame([$profile->id], $this->profiles->saved);
    }
}
