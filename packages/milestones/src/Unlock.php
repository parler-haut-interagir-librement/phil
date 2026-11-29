<?php

declare(strict_types=1);

namespace Phil\Milestones;

/**
 * How a reached milestone unlocks.
 */
enum Unlock: string
{
    /** On its own, as soon as the counter reaches its threshold. */
    case Automatic = 'automatic';

    /** Only when an administrator unlocks it; reaching its threshold puts it in the list awaiting approval. */
    case ByAdministration = 'by_administration';
}
