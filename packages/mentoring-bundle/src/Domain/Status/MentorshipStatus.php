<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Status;

/**
 * Where a mentorship stands: proposed until both people accept it, active until it is completed or withdrawn, and
 * declined when either person refuses it.
 */
enum MentorshipStatus: string
{
    case Proposed = 'proposed';
    case Active = 'active';
    case Completed = 'completed';
    case Withdrawn = 'withdrawn';
    case Declined = 'declined';

    /**
     * Whether the mentorship still holds a place in the mentor's capacity: proposed or active.
     */
    public function isLive(): bool
    {
        return self::Proposed === $this || self::Active === $this;
    }
}
