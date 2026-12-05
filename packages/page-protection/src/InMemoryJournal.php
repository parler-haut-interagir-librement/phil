<?php

declare(strict_types=1);

namespace Phil\PageProtection;

use Phil\PageProtection\Contract\JournalInterface;

/**
 * The protection journal in memory, for tests and scripts.
 */
final class InMemoryJournal implements JournalInterface
{
    /** @var list<JournalEntry> */
    private array $entries = [];

    public function record(JournalEntry $entry): void
    {
        $this->entries[] = $entry;
    }

    public function of(string $subject): array
    {
        return array_values(array_filter($this->entries, static fn (JournalEntry $entry): bool => $entry->subject === $subject));
    }

    public function replaceMember(string $member, string $replacement): int
    {
        $changed = 0;

        foreach ($this->entries as $index => $entry) {
            if ($entry->actor === $member) {
                $this->entries[$index] = $entry->withActor($replacement);
                ++$changed;
            }
        }

        return $changed;
    }
}
