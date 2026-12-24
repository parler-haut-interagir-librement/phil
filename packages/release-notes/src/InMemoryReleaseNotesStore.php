<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes;

use DateTimeImmutable;
use Override;
use Phil\ReleaseNotes\Contract\ReleaseNotesStore;

/**
 * Keeps the notes in memory, for tests and for an application that only shows the notes of its current run.
 */
final class InMemoryReleaseNotesStore implements ReleaseNotesStore
{
    /** @var array<string, ReleaseNote> by identifier, in the order kept */
    private array $notes = [];

    #[Override]
    public function add(ReleaseNote $note): bool
    {
        if (isset($this->notes[$note->id])) {
            return false;
        }

        $this->notes[$note->id] = $note;

        return true;
    }

    #[Override]
    public function latest(string $locale, array $audiences, int $limit): array
    {
        $notes = array_reverse($this->matching($locale, $audiences, null));
        usort($notes, static fn (ReleaseNote $a, ReleaseNote $b): int => $b->publishedAt <=> $a->publishedAt);

        return \array_slice($notes, 0, $limit);
    }

    #[Override]
    public function countSince(string $locale, array $audiences, ?DateTimeImmutable $since): int
    {
        return \count($this->matching($locale, $audiences, $since));
    }

    /**
     * @param list<Audience> $audiences
     *
     * @return list<ReleaseNote>
     */
    private function matching(string $locale, array $audiences, ?DateTimeImmutable $since): array
    {
        $matching = [];

        foreach ($this->notes as $note) {
            if ($note->locale === $locale && \in_array($note->line->audience, $audiences, true) && (!$since instanceof DateTimeImmutable || $note->publishedAt > $since)) {
                $matching[] = $note;
            }
        }

        return $matching;
    }
}
