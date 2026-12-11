<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Domain;

/**
 * Where a mention stands: received and not yet verified, held for a moderator, shown, refused by a moderator, rejected
 * by its verification (no answer, or no link to the target), or gone (its page answers 410, or no longer links to the
 * target after it was shown).
 */
enum MentionStatus: string
{
    case Pending = 'pending';
    case Held = 'held';
    case Approved = 'approved';
    case Refused = 'refused';
    case Rejected = 'rejected';
    case Gone = 'gone';

    /**
     * Whether the mention is shown beside its target.
     */
    public function isShown(): bool
    {
        return self::Approved === $this;
    }

    /**
     * Whether a moderator decided it: a new verification keeps it.
     */
    public function isDecided(): bool
    {
        return self::Approved === $this || self::Refused === $this;
    }

    /**
     * Whether nothing of the mention is shown nor waits: its verification rejected it, or its page is gone. The purge
     * erases it once the retention is past.
     */
    public function isDiscarded(): bool
    {
        return self::Rejected === $this || self::Gone === $this;
    }
}
