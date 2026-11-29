<?php

declare(strict_types=1);

namespace Phil\WatchedWords;

/**
 * What becomes of a scanned text as a whole.
 */
enum Outcome: string
{
    /** Published, rewritten when the scan says so. */
    case Publish = 'publish';

    /** Kept for a moderator's approval: a hold entry matched, or the scan could not be finished. */
    case Hold = 'hold';

    /** Refused: a block entry matched. */
    case Block = 'block';
}
