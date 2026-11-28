<?php

declare(strict_types=1);

namespace Phil\PeerReview\Grading;

/**
 * The grades of an activity: one per submission, one per participant, each with what it rests on.
 */
final readonly class Grades
{
    /**
     * @param list<WorkGrade>        $works        in the order of the submissions
     * @param list<ParticipantGrade> $participants ordered by participant identifier
     */
    public function __construct(
        public array $works,
        public array $participants,
    ) {
    }

    public function work(string $submission): ?WorkGrade
    {
        return array_find($this->works, static fn (WorkGrade $grade): bool => $grade->submission === $submission);
    }

    public function participant(string $participant): ?ParticipantGrade
    {
        return array_find($this->participants, static fn (ParticipantGrade $grade): bool => $grade->participant === $participant);
    }
}
