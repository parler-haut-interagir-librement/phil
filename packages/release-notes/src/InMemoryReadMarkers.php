<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes;

use DateTimeImmutable;
use Override;
use Phil\ReleaseNotes\Contract\ReadMarkers;

/**
 * Keeps when each member last read the notes in memory, for tests.
 */
final class InMemoryReadMarkers implements ReadMarkers
{
    /** @var array<string, DateTimeImmutable> */
    private array $markers = [];

    #[Override]
    public function lastRead(string $member): ?DateTimeImmutable
    {
        return $this->markers[$member] ?? null;
    }

    #[Override]
    public function markRead(string $member, DateTimeImmutable $at): void
    {
        $this->markers[$member] = $at;
    }
}
