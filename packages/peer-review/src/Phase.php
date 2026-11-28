<?php

declare(strict_types=1);

namespace Phil\PeerReview;

/**
 * The phases of an activity, in their order. Submission and assessment always come; calibration and grading only
 * when the schedule dates them.
 */
enum Phase: string
{
    /** Before the first dated phase. */
    case NotStarted = 'not-started';

    /** The participants hand in their work, and may hand it in again until the phase ends. */
    case Submission = 'submission';

    /** The reviewers assess pre-graded examples until they agree with the reference, before assessing peers. */
    case Calibration = 'calibration';

    /** The reviewers assess the work allocated to them, and their own work when the activity asks for it. */
    case Assessment = 'assessment';

    /** The teachers read the grades, assess what needs it, and the grades are shown to the participants. */
    case Grading = 'grading';

    /** After the last dated phase: nothing changes any more. */
    case Closed = 'closed';

    public function position(): int
    {
        return match ($this) {
            self::NotStarted => 0,
            self::Submission => 1,
            self::Calibration => 2,
            self::Assessment => 3,
            self::Grading => 4,
            self::Closed => 5,
        };
    }

    /**
     * Whether this phase comes after the other one.
     */
    public function isAfter(self $other): bool
    {
        return $this->position() > $other->position();
    }
}
