<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

/**
 * The three measures a member takes, each one holding the one before it.
 *
 * - `Mute`: the member is no longer notified of what the target does; its content stays in sight.
 * - `Ignore`: muted, its content hidden from the member, and, for a member, their direct messages refused.
 * - `Block`: ignored, and every interaction between the two members refused, both ways. Only a member is blocked.
 *
 * The target is never told: nothing in the library shows a member who restricts them.
 */
enum RestrictionLevel: string
{
    case Mute = 'mute';
    case Ignore = 'ignore';
    case Block = 'block';

    /**
     * Whether the target's content is hidden from the member who holds the measure.
     */
    public function hides(): bool
    {
        return self::Mute !== $this;
    }

    /**
     * Whether the measure refuses an interaction between the two members.
     *
     * @param bool $fromTarget whether the target acts toward the member who holds the measure; otherwise the holder acts
     *                         toward the target
     */
    public function refuses(Interaction $interaction, bool $fromTarget): bool
    {
        return match ($this) {
            self::Block => true,
            self::Ignore => $fromTarget && Interaction::Message === $interaction,
            self::Mute => false,
        };
    }
}
