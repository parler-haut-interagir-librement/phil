<?php

declare(strict_types=1);

namespace Phil\Milestones;

/**
 * What becomes of an unlocked milestone's reward once the goal closes.
 */
enum RewardTerm: string
{
    /** It stays: a published announcement, an added chapter, a badge; it belongs to the goal's archive. */
    case Kept = 'kept';

    /** It lasts while the goal is open: a discount, an early access, a perk of the campaign. */
    case UntilClose = 'until_close';
}
