<?php

declare(strict_types=1);

namespace Phil\PageProtection\Contract;

use Phil\PageProtection\JournalEntry;

/**
 * The protection journal: every change, in the order it happened, never rewritten but for the erasure of a member.
 */
interface JournalInterface
{
    public function record(JournalEntry $entry): void;

    /**
     * The lines of a subject, the oldest first.
     *
     * @return list<JournalEntry>
     */
    public function of(string $subject): array;

    /**
     * Gives the lines of a member to another identifier, and says how many changed.
     */
    public function replaceMember(string $member, string $replacement): int;
}
