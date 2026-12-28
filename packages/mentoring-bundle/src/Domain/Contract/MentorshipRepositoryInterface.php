<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Contract;

use Phil\MentoringBundle\Domain\Model\Mentorship;
use Phil\MentoringBundle\Domain\Model\Program;

/**
 * Where the mentorships are kept.
 */
interface MentorshipRepositoryInterface
{
    public function get(string $id): ?Mentorship;

    public function save(Mentorship $mentorship): void;

    /**
     * The proposed or active mentorship of a mentor and a mentee in a program, if any.
     */
    public function live(Program $program, string $mentor, string $mentee): ?Mentorship;

    /**
     * The proposed or active mentorship of a mentee in a program, with any mentor, if any.
     */
    public function liveOfMentee(Program $program, string $mentee): ?Mentorship;

    /**
     * How many proposed or active mentorships each mentor holds in a program; a mentor with none is left out.
     *
     * @param list<string> $mentors
     *
     * @return array<string, int> by mentor
     */
    public function liveCounts(Program $program, array $mentors): array;

    /**
     * The mentorships a participant takes part in, as mentor or mentee, in every program, at most `$limit`.
     *
     * @return list<Mentorship> the most recently proposed first
     */
    public function ofParticipant(string $participant, int $limit): array;

    /**
     * Every mentorship of a participant, whatever their role, a page at a time, for their export and their erasure.
     *
     * @param string|null $after the identifier of the last mentorship read, null for the first page
     * @param bool        $live  only those proposed or active
     *
     * @return list<Mentorship> by identifier
     */
    public function involving(string $participant, int $limit, ?string $after = null, bool $live = false): array;
}
