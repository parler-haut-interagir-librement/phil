<?php

declare(strict_types=1);

namespace Phil\ReadingProgress;

/**
 * How `Document::locate()` found a stored position again in the current document. The values are fit for a database
 * column or a translation key.
 */
enum Anchoring: string
{
    /** The block holds the quote at the stored offset, or the position has no quote and its offset still fits. */
    case Exact = 'exact';

    /** The quote is found elsewhere: nearer the stored offset in the same block, or first in another block. */
    case Moved = 'moved';

    /** The block remains but no longer holds the quote, or is now shorter: the offset is kept within its text. */
    case Clamped = 'clamped';

    /** Neither the block nor the quote remains: the reader starts again or picks a place. */
    case Lost = 'lost';
}
