<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Status;

/**
 * Why a request is refused, for the application to word in its reader's language.
 */
enum RefusalReason: string
{
    /** The person is neither the mentor nor the mentee of the mentorship. */
    case NotAParticipant = 'not_a_participant';

    /** The mentor declared no mentor profile in the program. */
    case NoMentorProfile = 'no_mentor_profile';

    /** The mentee declared no mentee profile in the program. */
    case NoMenteeProfile = 'no_mentee_profile';

    /** The mentor's profile is closed to proposals. */
    case MentorClosed = 'mentor_closed';

    /** The mentor holds as many mentorships as their capacity. */
    case MentorFull = 'mentor_full';

    /** The mentee holds a proposed or active mentorship in the program already. */
    case MenteeTaken = 'mentee_taken';

    public function message(): string
    {
        return match ($this) {
            self::NotAParticipant => 'Only the mentor or the mentee does this.',
            self::NoMentorProfile => 'The mentor has no mentor profile in this program.',
            self::NoMenteeProfile => 'The mentee has no mentee profile in this program.',
            self::MentorClosed => 'The mentor takes no new mentorship.',
            self::MentorFull => 'The mentor holds as many mentorships as they take.',
            self::MenteeTaken => 'The mentee already has a mentorship in this program.',
        };
    }
}
