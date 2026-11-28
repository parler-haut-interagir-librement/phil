<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

/**
 * What the reader sees of a choice whose condition fails.
 */
enum WhenLocked: string
{
    /** The choice is left out, as if the node did not hold it. */
    case Hide = 'hide';

    /** The choice is listed as locked, with the explanation of its condition: what remains to be done. */
    case Show = 'show';
}
