<?php

declare(strict_types=1);

namespace Phil\Milestones;

/**
 * Whether the public sees a milestone before it unlocks.
 */
enum Visibility: string
{
    /** Shown from the start, and offered as the next milestone. */
    case Published = 'published';

    /** A surprise: kept out of what the public sees, and out of the next milestone, until it unlocks. */
    case Hidden = 'hidden';
}
