<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Contract;

use Phil\MentoringBundle\Domain\Model\Meeting;
use Phil\MentoringBundle\Domain\Model\Mentorship;

/**
 * Where the meetings are kept.
 */
interface MeetingRepositoryInterface
{
    public function save(Meeting $meeting): void;

    /**
     * The meeting of a mentorship that ended last, if any.
     */
    public function last(Mentorship $mentorship): ?Meeting;

    /**
     * A mentorship's meetings, at most `$limit`.
     *
     * @return list<Meeting> the most recent first
     */
    public function ofMentorship(Mentorship $mentorship, int $limit): array;

    /**
     * Every meeting of the mentorships of a participant, a page at a time, for their export.
     *
     * @param string|null $after the identifier of the last meeting read, null for the first page
     *
     * @return list<Meeting> by identifier
     */
    public function involving(string $participant, int $limit, ?string $after = null): array;
}
