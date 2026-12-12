<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Collaboration;

/**
 * What a participant may do on a board, each role allowing what the ones before it allow.
 */
enum Role: string
{
    /** Sees the board, the laser pointers and the presenter's view. */
    case Viewer = 'viewer';
    /** Draws, writes, moves and erases, and points with the laser. */
    case Editor = 'editor';
    /** Also clears the board and leads the others' view. */
    case Facilitator = 'facilitator';

    public function allows(self $needed): bool
    {
        return array_search($this, self::cases(), true) >= array_search($needed, self::cases(), true);
    }
}
