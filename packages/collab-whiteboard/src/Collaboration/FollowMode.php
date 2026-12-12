<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Collaboration;

/**
 * How the participants follow the presenter's view.
 */
enum FollowMode: string
{
    /** Every participant's view jumps to the presenter's, then is theirs again. */
    case Once = 'once';
    /** Every participant's view follows the presenter's until they stop. */
    case Continuous = 'continuous';
    /** The participants' views are their own again. */
    case Stop = 'stop';
}
