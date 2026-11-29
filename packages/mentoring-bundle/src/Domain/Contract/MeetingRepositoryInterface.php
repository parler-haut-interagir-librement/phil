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
}
