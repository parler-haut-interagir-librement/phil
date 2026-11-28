<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

/**
 * Whether a node leads on or ends the reading.
 */
enum NodeKind: string
{
    /** A page the reader leaves by one of its choices. */
    case Passage = 'passage';

    /** A page that ends the reading, with no choice, and an outcome when the story gives one. */
    case Ending = 'ending';
}
