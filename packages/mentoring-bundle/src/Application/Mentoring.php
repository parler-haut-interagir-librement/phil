<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Application;

use Closure;
use DateTimeImmutable;
use Generator;
use Phil\MentoringBundle\Application\Exception\MentoringRefused;
use Phil\MentoringBundle\Application\Exception\NotFound;
use Phil\MentoringBundle\Domain\Contract\MeetingRepositoryInterface;
use Phil\MentoringBundle\Domain\Contract\MentorshipRepositoryInterface;
use Phil\MentoringBundle\Domain\Contract\NoteRepositoryInterface;
use Phil\MentoringBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\MentoringBundle\Domain\Contract\ProgramRepositoryInterface;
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
use Phil\MentoringBundle\Domain\Model\Profile;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\MentorshipStatus;
use Phil\MentoringBundle\Domain\Status\RefusalReason;
use Phil\MentoringBundle\Domain\Status\Role;
use Phil\MentoringBundle\Domain\Status\Visibility;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Programs, the profiles declared in them, and the mentorships that pair a mentor with a mentee: suggested by the
 * criteria both declared, proposed, accepted by both, followed by their agreement, meetings and notes, then completed
 * or withdrawn. The events go out once the change is saved, and carry identifiers only.
 *
 * A proposal runs under the locks of the mentee's profile, then the mentor's: it reads the mentorships each holds,
 * decides and saves before another proposal on either reads anything, so that a mentor never holds more mentorships
 * than their capacity and a mentee never more than one per program. Two other changes to one mentorship at the same
 * moment are caught by its version: the second fails with Doctrine's optimistic lock exception, to be tried again.
 */
final readonly class Mentoring
{
    /** The most open mentors read for one suggestion. */
    public const int CANDIDATES = 1_000;

    /** The mentorships, the meetings or the notes an export or an erasure reads at a time. */
    public const int EXPORT_PAGE = 200;

    /** The most rows one listing returns. */
    public const int MAX_LIST = 100;

    /**
     * @param int $maxMentees     the most mentorships a mentor's capacity allows
     * @param int $maxSuggestions the most mentors one suggestion returns
     */
    public function __construct(
        private ProgramRepositoryInterface $programs,
        private ProfileRepositoryInterface $profiles,
        private MentorshipRepositoryInterface $mentorships,
        private MeetingRepositoryInterface $meetings,
        private NoteRepositoryInterface $notes,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private int $maxMentees = 5,
        private int $maxSuggestions = 10,
        private Matcher $matcher = new Matcher(),
    ) {
    }

    /**
     * @throws InvalidMentoring when the title is empty or too long
     */
    public function createProgram(string $title): Program
    {
        $program = Program::create($title, $this->clock->now());
        $this->programs->save($program);

        return $program;
    }

    /**
     * Declares a participant's criteria in a program, as a mentor or a mentee; declaring again replaces the criteria of
     * the same profile.
     *
     * @param list<string> $topics    the topics brought or sought
     * @param list<string> $languages the languages spoken, as ISO 639 codes
     * @param int          $capacity  the mentorships a mentor holds at once; a mentee holds one
     *
     * @throws NotFound         when the program does not exist
     * @throws InvalidMentoring when a value is out of bounds, or the capacity above `max_mentees`
     */
    public function declare(string $programId, string $participant, Role $role, array $topics, array $languages, int $capacity = 1): Profile
    {
        $program = $this->program($programId);

        if ($capacity > $this->maxMentees) {
            throw InvalidMentoring::because(\sprintf('A mentor holds at most %d mentorships.', $this->maxMentees));
        }

        $profile = $this->profiles->find($program, $participant, $role);

        if ($profile instanceof Profile) {
            $profile->redeclare($topics, $languages, $capacity);
        } else {
            $profile = Profile::declare($program, $participant, $role, $topics, $languages, $capacity, $this->clock->now());
        }

        $this->profiles->save($profile);

        return $profile;
    }

    /**
     * Opens a profile to suggestions and proposals, or closes it; its mentorships are kept.
     *
     * @throws NotFound when the profile does not exist
     */
    public function open(string $profileId, bool $open): Profile
    {
        $profile = $this->profiles->get($profileId) ?? throw NotFound::profile($profileId);
        $profile->open($open);

        $this->profiles->save($profile);

        return $profile;
    }

    /**
     * The mentors that fit a mentee's declared criteria, the best first.
     *
     * @return list<Suggestion> at most `$limit`, and never more than `max_suggestions`
     *
     * @throws NotFound         when the program does not exist
     * @throws MentoringRefused when the mentee has no mentee profile in the program
     */
    public function suggest(string $programId, string $mentee, int $limit = 10): array
    {
        $program = $this->program($programId);
        $profile = $this->profiles->find($program, $mentee, Role::Mentee) ?? throw new MentoringRefused(RefusalReason::NoMenteeProfile);
        $mentors = $this->profiles->openMentors($program, self::CANDIDATES);
        $loads = $this->mentorships->liveCounts($program, array_map(static fn (Profile $mentor): string => $mentor->participant(), $mentors));
        $live = $this->mentorships->liveOfMentee($program, $mentee);

        return $this->matcher->rank($profile, $mentors, $loads, $live instanceof Mentorship ? [$live->mentor()] : [], min($limit, $this->maxSuggestions));
    }

    /**
     * Proposes a mentorship to a mentor and a mentee who both declared a profile in the program. A proposal made by one
     * of them counts as their acceptance. A pair that holds a proposed or active mentorship gets it back, unchanged.
     *
     * @param string|null $proposedBy the participant who proposes it; null for the application
     *
     * @throws NotFound         when the program does not exist
     * @throws MentoringRefused when a profile is missing, the mentor closed or full, or the mentee taken
     * @throws InvalidMentoring when both are the same person
     */
    public function propose(string $programId, string $mentor, string $mentee, ?string $proposedBy = null): Mentorship
    {
        $program = $this->program($programId);
        $menteeProfile = $this->profiles->find($program, $mentee, Role::Mentee) ?? throw new MentoringRefused(RefusalReason::NoMenteeProfile);
        $mentorProfile = $this->profiles->find($program, $mentor, Role::Mentor) ?? throw new MentoringRefused(RefusalReason::NoMentorProfile);

        [$mentorship, $created] = $this->profiles->exclusively($menteeProfile, fn (): array => $this->profiles->exclusively($mentorProfile, function () use ($program, $mentorProfile, $mentor, $mentee): array {
            $existing = $this->mentorships->live($program, $mentor, $mentee);

            if ($existing instanceof Mentorship) {
                return [$existing, false];
            }

            if ($this->mentorships->liveOfMentee($program, $mentee) instanceof Mentorship) {
                throw new MentoringRefused(RefusalReason::MenteeTaken);
            }

            if (!$mentorProfile->isOpen()) {
                throw new MentoringRefused(RefusalReason::MentorClosed);
            }

            if (($this->mentorships->liveCounts($program, [$mentor])[$mentor] ?? 0) >= $mentorProfile->capacity()) {
                throw new MentoringRefused(RefusalReason::MentorFull);
            }

            $mentorship = Mentorship::propose($program, $mentor, $mentee, $this->clock->now());
            $this->mentorships->save($mentorship);

            return [$mentorship, true];
        }));

        if ($created) {
            $this->dispatch(new MentorshipProposed($mentorship->id, $program->id));

            if (null !== $proposedBy && $mentorship->involves($proposedBy)) {
                $this->accept($mentorship->id, $proposedBy);
            }
        }

        return $mentorship;
    }

    /**
     * Records a person's acceptance; the mentorship starts with the second one.
     *
     * @throws NotFound         when the mentorship does not exist
     * @throws MentoringRefused when the participant is neither of its people
     * @throws InvalidMentoring when it is not proposed
     */
    public function accept(string $mentorshipId, string $participant): Mentorship
    {
        $mentorship = $this->mentorshipOf($mentorshipId, $participant);

        $started = $mentorship->accept($participant, $this->clock->now());
        $this->mentorships->save($mentorship);

        if ($started) {
            $this->dispatch(new MentorshipStarted($mentorship->id));
        }

        return $mentorship;
    }

    /**
     * Refuses a proposed mentorship.
     *
     * @throws NotFound         when the mentorship does not exist
     * @throws MentoringRefused when the participant is neither of its people
     * @throws InvalidMentoring when it is not proposed
     */
    public function decline(string $mentorshipId, string $participant): Mentorship
    {
        $mentorship = $this->mentorshipOf($mentorshipId, $participant);
        $mentorship->decline($this->clock->now());

        $this->mentorships->save($mentorship);
        $this->dispatch(new MentorshipDeclined($mentorship->id));

        return $mentorship;
    }

    /**
     * Sets the agreement of a proposed or active mentorship: its goals, how often its people meet, and when it ends.
     *
     * @param list<string> $goals
     *
     * @throws NotFound         when the mentorship does not exist
     * @throws MentoringRefused when the participant is neither of its people
     * @throws InvalidMentoring when it is closed, or a value out of bounds
     */
    public function agree(string $mentorshipId, string $participant, array $goals, ?int $frequencyDays = null, ?DateTimeImmutable $endsOn = null): Mentorship
    {
        $mentorship = $this->mentorshipOf($mentorshipId, $participant);
        $mentorship->agree($goals, $frequencyDays, $endsOn, $this->clock->now());

        $this->mentorships->save($mentorship);

        return $mentorship;
    }

    /**
     * Marks a goal of the agreement reached; a goal reached already is left as it was.
     *
     * @param int $goal the goal's position in the agreement, from 0
     *
     * @throws NotFound         when the mentorship does not exist
     * @throws MentoringRefused when the participant is neither of its people
     * @throws InvalidMentoring when it is not active, or holds no such goal
     */
    public function reachGoal(string $mentorshipId, string $participant, int $goal): Mentorship
    {
        $mentorship = $this->mentorshipOf($mentorshipId, $participant);

        if ($mentorship->reach($goal, $this->clock->now())) {
            $this->mentorships->save($mentorship);
            $this->dispatch(new GoalReached($mentorship->id, $goal));
        }

        return $mentorship;
    }

    /**
     * Records a meeting the people of an active mentorship held.
     *
     * @throws NotFound         when the mentorship does not exist
     * @throws MentoringRefused when the participant is neither of its people
     * @throws InvalidMentoring when it is not active, or the moments out of bounds
     */
    public function recordMeeting(string $mentorshipId, string $participant, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): Meeting
    {
        $mentorship = $this->mentorshipOf($mentorshipId, $participant);

        if (MentorshipStatus::Active !== $mentorship->status()) {
            throw InvalidMentoring::because('Only an active mentorship records its meetings.');
        }

        $meeting = Meeting::held($mentorship, $startsAt, $endsAt, $this->clock->now());
        $this->meetings->save($meeting);
        $this->dispatch(new MeetingRecorded($meeting->id, $mentorship->id));

        return $meeting;
    }

    /**
     * The moment the next meeting is due: the agreed number of days after the end of the last meeting, or after the
     * start when none was held. Null when the mentorship is not active or its agreement sets no frequency.
     *
     * @throws NotFound when the mentorship does not exist
     */
    public function nextMeetingDue(string $mentorshipId): ?DateTimeImmutable
    {
        $mentorship = $this->mentorship($mentorshipId);
        $days = $mentorship->frequencyDays();
        $startedAt = $mentorship->startedAt();

        if (null === $days || !$startedAt instanceof DateTimeImmutable || $mentorship->endedAt() instanceof DateTimeImmutable) {
            return null;
        }

        $from = $this->meetings->last($mentorship)?->endsAt() ?? $startedAt;

        return $from->modify(\sprintf('+%d days', $days));
    }

    /**
     * A mentorship's meetings.
     *
     * @return list<Meeting> the most recent first, at most `$limit` and never more than 100
     *
     * @throws NotFound         when the mentorship does not exist
     * @throws MentoringRefused when the participant is neither of its people
     */
    public function meetings(string $mentorshipId, string $participant, int $limit = 20): array
    {
        return $this->meetings->ofMentorship($this->mentorshipOf($mentorshipId, $participant), $this->bounded($limit));
    }

    /**
     * Writes a note on a mentorship, open or closed: shared with the other person, or kept private.
     *
     * @throws NotFound         when the mentorship does not exist
     * @throws MentoringRefused when the author is neither of its people
     * @throws InvalidMentoring when the body is empty or too long
     */
    public function addNote(string $mentorshipId, string $author, string $body, Visibility $visibility = Visibility::Private): Note
    {
        $note = Note::write($this->mentorshipOf($mentorshipId, $author), $author, $visibility, $body, $this->clock->now());
        $this->notes->save($note);

        if (Visibility::Shared === $visibility) {
            $this->dispatch(new SharedNoteAdded($note->id, $mentorshipId));
        }

        return $note;
    }

    /**
     * The notes of a mentorship a participant reads: theirs, and the other person's shared ones.
     *
     * @return list<Note> the most recent first, at most `$limit` and never more than 100
     *
     * @throws NotFound         when the mentorship does not exist
     * @throws MentoringRefused when the participant is neither of its people
     */
    public function notes(string $mentorshipId, string $participant, int $limit = 20): array
    {
        return $this->notes->readBy($this->mentorshipOf($mentorshipId, $participant), $participant, $this->bounded($limit));
    }

    /**
     * Completes an active mentorship; `MentorshipCompleted` is the place to ask both people for their review.
     *
     * @throws NotFound         when the mentorship does not exist
     * @throws MentoringRefused when the participant is neither of its people
     * @throws InvalidMentoring when it is not active
     */
    public function complete(string $mentorshipId, string $participant): Mentorship
    {
        $mentorship = $this->mentorshipOf($mentorshipId, $participant);
        $mentorship->complete($this->clock->now());

        $this->mentorships->save($mentorship);
        $this->dispatch(new MentorshipCompleted($mentorship->id));

        return $mentorship;
    }

    /**
     * Takes back a proposal, or stops an active mentorship early.
     *
     * @throws NotFound         when the mentorship does not exist
     * @throws MentoringRefused when the participant is neither of its people
     * @throws InvalidMentoring when it is closed already
     */
    public function withdraw(string $mentorshipId, string $participant): Mentorship
    {
        $mentorship = $this->mentorshipOf($mentorshipId, $participant);
        $this->close($mentorship);

        return $mentorship;
    }

    /**
     * The mentorships a participant takes part in, as mentor or mentee, in every program.
     *
     * @return list<Mentorship> the most recently proposed first, at most `$limit` and never more than 100
     */
    public function mentorshipsOf(string $participant, int $limit = 20): array
    {
        return $this->mentorships->ofParticipant($participant, $this->bounded($limit));
    }

    /**
     * What the mentoring holds about a participant, for an access request: their profiles, their mentorships without
     * the other person's name, the meetings of these and the notes they wrote, never those of the other person. The
     * meetings and the notes name their mentorship by its identifier.
     *
     * @return array{profiles: list<array<string, mixed>>, mentorships: list<array<string, mixed>>, meetings: list<array<string, mixed>>, notes: list<array<string, mixed>>}
     */
    public function export(string $participant): array
    {
        $mentorships = [];
        $meetings = [];
        $notes = [];

        foreach ($this->every(fn (?string $after): array => $this->mentorships->involving($participant, self::EXPORT_PAGE, $after)) as $mentorship) {
            $mentorships[] = [
                'id' => $mentorship->id,
                'program' => $mentorship->program()->title(),
                'role' => ($participant === $mentorship->mentor() ? Role::Mentor : Role::Mentee)->value,
                'status' => $mentorship->status()->value,
                'goals' => $mentorship->goals(),
                'frequency_days' => $mentorship->frequencyDays(),
                'proposed_at' => $mentorship->proposedAt()->format(\DATE_ATOM),
                'started_at' => $mentorship->startedAt()?->format(\DATE_ATOM),
                'ends_on' => $mentorship->endsOn()?->format(\DATE_ATOM),
                'ended_at' => $mentorship->endedAt()?->format(\DATE_ATOM),
            ];
        }

        foreach ($this->every(fn (?string $after): array => $this->meetings->involving($participant, self::EXPORT_PAGE, $after)) as $meeting) {
            $meetings[] = [
                'mentorship' => $meeting->mentorship()->id,
                'starts_at' => $meeting->startsAt()->format(\DATE_ATOM),
                'ends_at' => $meeting->endsAt()->format(\DATE_ATOM),
            ];
        }

        foreach ($this->every(fn (?string $after): array => $this->notes->writtenBy($participant, self::EXPORT_PAGE, $after)) as $note) {
            $notes[] = [
                'mentorship' => $note->mentorship()->id,
                'body' => $note->body(),
                'visibility' => $note->visibility()->value,
                'created_at' => $note->createdAt()->format(\DATE_ATOM),
            ];
        }

        return [
            'profiles' => array_map(static fn (Profile $profile): array => [
                'program' => $profile->program()->title(),
                'role' => $profile->role()->value,
                'topics' => $profile->topics(),
                'languages' => $profile->languages(),
                'capacity' => $profile->capacity(),
                'open' => $profile->isOpen(),
                'created_at' => $profile->createdAt()->format(\DATE_ATOM),
            ], $this->profiles->ofParticipant($participant)),
            'mentorships' => $mentorships,
            'meetings' => $meetings,
            'notes' => $notes,
        ];
    }

    /**
     * Forgets a participant: their proposed and active mentorships are withdrawn, however many closed ones they have,
     * the notes they wrote and their profiles removed. Their closed mentorships stay, under the identifier the
     * application gave, for its records.
     */
    public function forget(string $participant): void
    {
        foreach ($this->every(fn (?string $after): array => $this->mentorships->involving($participant, self::EXPORT_PAGE, $after, live: true)) as $mentorship) {
            $this->close($mentorship);
        }

        $this->notes->removeByAuthor($participant);

        foreach ($this->profiles->ofParticipant($participant) as $profile) {
            $this->profiles->remove($profile);
        }
    }

    /**
     * @throws NotFound when the mentorship does not exist
     */
    public function mentorship(string $id): Mentorship
    {
        return $this->mentorships->get($id) ?? throw NotFound::mentorship($id);
    }

    /**
     * Every row of a list read by pages, each page after the last identifier of the one before.
     *
     * @template T of Mentorship|Meeting|Note
     *
     * @param Closure(?string): list<T> $page
     *
     * @return Generator<int, T>
     */
    private function every(Closure $page): Generator
    {
        $after = null;

        while ([] !== $rows = $page($after)) {
            foreach ($rows as $row) {
                $after = $row->id;

                yield $row;
            }
        }
    }

    private function close(Mentorship $mentorship): void
    {
        $mentorship->withdraw($this->clock->now());
        $this->mentorships->save($mentorship);
        $this->dispatch(new MentorshipWithdrawn($mentorship->id));
    }

    private function mentorshipOf(string $id, string $participant): Mentorship
    {
        $mentorship = $this->mentorship($id);

        if (!$mentorship->involves($participant)) {
            throw new MentoringRefused(RefusalReason::NotAParticipant);
        }

        return $mentorship;
    }

    private function program(string $id): Program
    {
        return $this->programs->get($id) ?? throw NotFound::program($id);
    }

    private function bounded(int $limit): int
    {
        return max(1, min($limit, self::MAX_LIST));
    }

    private function dispatch(object $event): void
    {
        $this->events?->dispatch($event);
    }
}
