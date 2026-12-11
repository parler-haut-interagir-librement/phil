<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

/**
 * Whether an introduced partner came to the meeting, noted by the author for themselves alone: no score, no count
 * shown to anyone else, so that a missed meeting never follows a member around.
 */
enum Attendance: string
{
    case Came = 'came';

    /** Cancelled ahead, or kept away by something outside their control. */
    case Excused = 'excused';

    case Absent = 'absent';
}
